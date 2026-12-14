<?php

namespace Tests\Feature\Catalog;

use App\Console\Commands\MatchCatalog;
use App\Models\Anime;
use App\Models\AnimeList;
use App\Models\CatalogMatch;
use App\Models\CatalogStaging;
use App\Models\Character;
use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\User;
use App\Services\Catalog\CatalogMatcher;
use App\Services\Catalog\TmdbId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CatalogSwitchTest extends TestCase
{
    use RefreshDatabase;

    private Anime $first;

    private Anime $second;

    private Anime $orphan;

    private FranchiseList $entry;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anime.provider' => 'anilist', 'services.myanimelist.client_id' => 'test-client', 'services.tmdb.token' => 'test-token']);
        Http::preventStrayRequests();

        $franchise = Franchise::factory()->create(['source' => 'anilist']);
        $franchise->animes()->delete();
        $this->first = Anime::factory()->create(['source' => 'anilist', 'external_id' => 154587, 'mal_id' => 52991, 'franchise_id' => $franchise->id, 'type' => 'TV', 'start_date' => '2023-09-29', 'title' => 'Sousou no Frieren']);
        $this->second = Anime::factory()->create(['source' => 'anilist', 'external_id' => 182255, 'mal_id' => 59978, 'franchise_id' => $franchise->id, 'type' => 'TV', 'start_date' => '2026-01-16']);
        $this->orphan = Anime::factory()->create(['source' => 'anilist', 'external_id' => 5, 'mal_id' => null, 'franchise_id' => $franchise->id, 'type' => 'OVA']);
        $franchise->update(['representative_anime_id' => $this->first->id]);
        $this->first->relatedAnimes()->attach($this->second->id, ['relation_type' => 'SEQUEL']);
        $this->entry = FranchiseList::factory()->create(['user_id' => User::factory()->create()->id, 'franchise_id' => $franchise->id, 'score' => 9]);
        AnimeList::factory()->create(['franchise_list_id' => $this->entry->id, 'anime_id' => $this->first->id, 'score' => 10]);
        $character = Character::factory()->create(['source' => 'anilist']);
        $character->characterImages()->create(['image_url' => 'https://s4.anilist.co/c.jpg']);
        $character->descriptions()->create(['origin' => 'provider', 'language' => 'en', 'text' => 'AniList text.', 'provider' => 'anilist', 'status' => 'approved']);
        $this->first->characters()->attach($character->id);
    }

    private function fakeMal(): void
    {
        Http::fake([
            'api.myanimelist.net/v2/anime/52991*' => Http::response(MyAnimeListClientTest::frieren(['related_anime' => [['node' => ['id' => 59978], 'relation_type' => 'sequel']]])),
            'api.myanimelist.net/v2/anime/59978*' => Http::response(MyAnimeListClientTest::frieren(['id' => 59978, 'title' => 'Sousou no Frieren 2nd Season', 'start_date' => '2026-01-16', 'related_anime' => [['node' => ['id' => 52991], 'relation_type' => 'prequel']]])),
        ]);
    }

    public function test_pareia_baixa_simula_e_troca_mantendo_os_ids_e_as_bibliotecas(): void
    {
        $this->fakeMal();
        $this->artisan('catalog:match', ['target' => 'mal'])->assertSuccessful();
        $this->assertSame(['mal_id', 'mal_id', 'none'], [
            CatalogMatch::where('anime_id', $this->first->id)->value('method'),
            CatalogMatch::where('anime_id', $this->second->id)->value('method'),
            CatalogMatch::where('anime_id', $this->orphan->id)->value('method'),
        ]);
        $this->artisan('catalog:fetch', ['target' => 'mal'])->expectsOutputToContain('Baixados agora: 2. Faltam: 0.')->assertSuccessful();

        $this->artisan('catalog:switch', ['target' => 'mal'])->expectsOutputToContain('Simulação: seriam trocados 2 animes.')->assertSuccessful();
        $this->assertSame('anilist', $this->first->fresh()->source);

        $this->artisan('catalog:switch', ['target' => 'mal', '--apply' => true])
            ->expectsConfirmation('Gravar a troca de anilist para mal? Faça o backup e pare os serviços antes.', 'yes')
            ->assertSuccessful();

        $first = $this->first->fresh();
        $this->assertSame(['mal', 52991, 'Sousou no Frieren', 'TV'], [$first->source, (int) $first->external_id, $first->title, $first->type]);
        $this->assertSame('mal', $this->second->fresh()->source);
        $this->assertSame('anilist', $this->orphan->fresh()->source);
        $this->assertSame('mal', $first->franchise->source);
        $this->assertDatabaseHas('franchise_lists', ['id' => $this->entry->id, 'franchise_id' => $first->franchise_id, 'score' => 9]);
        $this->assertDatabaseHas('anime_lists', ['franchise_list_id' => $this->entry->id, 'anime_id' => $first->id, 'score' => 10]);
        $this->assertDatabaseHas('anime_relations', ['anime_id' => $first->id, 'related_anime_id' => $this->second->id, 'relation_type' => 'SEQUEL']);
        $this->assertDatabaseHas('anime_relations', ['anime_id' => $this->second->id, 'related_anime_id' => $first->id, 'relation_type' => 'PREQUEL']);
        $this->assertSame(['https://cdn.myanimelist.net/l.jpg'], $first->images()->pluck('image_url')->all());
        $this->assertSame('An elf mage.', $first->descriptions()->where('origin', 'provider')->value('text'));
        $character = $first->characters()->first();
        $this->assertSame('mal', $character->source);
        $this->assertSame(0, $character->characterImages()->count());
        $this->assertSame(0, $character->descriptions()->count());
    }

    public function test_pareamento_manual_por_csv_nao_e_sobrescrito(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'match');
        $this->artisan('catalog:match', ['target' => 'mal', '--export' => $path])->assertSuccessful();
        $lines = array_map('str_getcsv', file($path, FILE_IGNORE_NEW_LINES));
        $this->assertSame('target_id', end($lines[0]));
        $this->assertCount(4, $lines);

        file_put_contents($path, "anime_id,target_id\n{$this->orphan->id},777\n{$this->second->id},abc\n");
        $this->artisan('catalog:match', ['target' => 'mal', '--import' => $path])->assertFailed();
        $this->assertDatabaseHas('catalog_matches', ['anime_id' => $this->orphan->id, 'target' => 'mal', 'external_id' => 777, 'method' => 'manual']);

        $this->artisan('catalog:match', ['target' => 'mal'])->assertSuccessful();
        $this->assertDatabaseHas('catalog_matches', ['anime_id' => $this->orphan->id, 'external_id' => 777, 'method' => 'manual']);
        @unlink($path);
    }

    public function test_tmdb_pareia_pelo_wikidata_e_pela_data_da_temporada(): void
    {
        Http::fake([
            'query.wikidata.org/*' => Http::response(['results' => ['bindings' => [['anilist' => ['value' => '154587'], 'tv' => ['value' => '209867']]]]]),
            'api.themoviedb.org/3/tv/209867*' => Http::response(['id' => 209867, 'seasons' => [
                ['season_number' => 0, 'air_date' => '2023-09-01'], ['season_number' => 1, 'air_date' => '2023-09-29'], ['season_number' => 2, 'air_date' => '2026-01-16'],
            ]]),
        ]);

        $this->artisan('catalog:match', ['target' => 'tmdb'])->assertSuccessful();

        $this->assertDatabaseHas('catalog_matches', ['anime_id' => $this->first->id, 'target' => 'tmdb', 'external_id' => TmdbId::season(209867, 1), 'method' => 'wikidata']);
        // A segunda temporada não tem ligação própria: usa a série da primeira, da mesma franquia.
        $this->assertDatabaseHas('catalog_matches', ['anime_id' => $this->second->id, 'external_id' => TmdbId::season(209867, 2), 'method' => 'wikidata_franchise']);
        $this->assertDatabaseHas('catalog_matches', ['anime_id' => $this->orphan->id, 'external_id' => null]);
    }

    public function test_ids_manuais_do_tmdb_e_temporada_mais_proxima(): void
    {
        $this->assertSame(TmdbId::season(209867, 2), MatchCatalog::parseTargetId('tmdb', 'tv:209867:2'));
        $this->assertSame(TmdbId::movie(129), MatchCatalog::parseTargetId('tmdb', 'movie:129'));
        $this->assertNull(MatchCatalog::parseTargetId('tmdb', '12345'));
        $seasons = [['season_number' => 1, 'air_date' => '2020-01-10'], ['season_number' => 2, 'air_date' => '2021-07-01']];
        $this->assertSame(2, CatalogMatcher::closestSeason($seasons, '2021-07-20', 'TV'));
        $this->assertNull(CatalogMatcher::closestSeason($seasons, '2023-01-01', 'TV'));
        $this->assertNull(CatalogMatcher::closestSeason($seasons, '2020-01-10', 'MOVIE'));
    }

    public function test_tmdb_busca_pelo_titulo_so_com_a_mesma_estreia(): void
    {
        $this->first->update(['title_english' => 'Frieren']);
        Http::fake([
            'query.wikidata.org/*' => Http::response(['results' => ['bindings' => []]]),
            'api.themoviedb.org/3/search/tv*' => Http::response(['results' => [
                ['id' => 1, 'original_language' => 'en', 'genre_ids' => [16]],
                ['id' => 209867, 'original_language' => 'ja', 'genre_ids' => [16, 10759]],
            ]]),
            'api.themoviedb.org/3/tv/209867*' => Http::response(['id' => 209867, 'seasons' => [
                ['season_number' => 1, 'air_date' => '2023-09-29'], ['season_number' => 2, 'air_date' => '2026-01-16'],
            ]]),
        ]);

        $this->artisan('catalog:match', ['target' => 'tmdb'])->assertSuccessful();

        $this->assertDatabaseHas('catalog_matches', ['anime_id' => $this->first->id, 'external_id' => TmdbId::season(209867, 1), 'method' => 'search']);
        $this->assertDatabaseHas('catalog_matches', ['anime_id' => $this->second->id, 'external_id' => TmdbId::season(209867, 2), 'method' => 'search_franchise']);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/tv/1?'));
    }

    public function test_relacao_para_temporada_sem_par_vai_para_a_mais_proxima_da_serie(): void
    {
        $naruto = TmdbId::season(46260, 1);
        $shippuden = TmdbId::season(31910, 1);
        foreach ([[$this->first, $naruto, []], [$this->second, $shippuden, [['relation_type' => 'PREQUEL', 'external_id' => TmdbId::season(46260, 4)]]]] as [$anime, $externalId, $relations]) {
            CatalogMatch::create(['anime_id' => $anime->id, 'target' => 'tmdb', 'external_id' => $externalId, 'method' => 'manual']);
            CatalogStaging::create(['target' => 'tmdb', 'external_id' => $externalId, 'relations' => $relations, 'anime' => [
                'external_id' => $externalId, 'title' => 'T'.$externalId, 'source' => 'tmdb', 'type' => 'TV', 'start_date' => $anime->start_date->toDateString(),
            ]]);
        }

        $this->artisan('catalog:switch', ['target' => 'tmdb', '--apply' => true])->expectsConfirmation('Gravar a troca de anilist para tmdb? Faça o backup e pare os serviços antes.', 'yes')->assertSuccessful();

        $this->assertDatabaseHas('anime_relations', ['anime_id' => $this->second->id, 'related_anime_id' => $this->first->id, 'relation_type' => 'PREQUEL']);
        $this->assertSame($this->first->fresh()->franchise_id, $this->second->fresh()->franchise_id);
        $this->assertSame(1, FranchiseList::where('user_id', $this->entry->user_id)->count());
    }
}
