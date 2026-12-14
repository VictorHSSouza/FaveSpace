<?php

namespace Tests\Feature\Catalog;

use App\Models\Anime;
use App\Services\AnimeService;
use App\Services\Catalog\TmdbId;
use App\Services\TmdbClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TmdbClientTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anime.provider' => 'tmdb', 'services.tmdb.token' => 'test-token']);
        Http::preventStrayRequests();
        $this->travelTo('2026-12-11');
    }

    private static function show(): array
    {
        return [
            'id' => 209867, 'name' => "Frieren: Beyond Journey's End", 'original_name' => '葬送のフリーレン', 'original_language' => 'ja',
            'overview' => 'An elf mage.', 'poster_path' => '/show.jpg', 'backdrop_path' => '/back.jpg', 'status' => 'Returning Series',
            'vote_average' => 8.8, 'vote_count' => 900, 'adult' => false, 'next_episode_to_air' => ['season_number' => 2],
            'genres' => [['id' => 16, 'name' => 'Animation'], ['id' => 10759, 'name' => 'Action & Adventure']],
            'production_companies' => [['id' => 3464, 'name' => 'Madhouse']],
            'keywords' => ['results' => [['id' => 210024, 'name' => 'anime']]],
            'seasons' => [
                ['season_number' => 0, 'name' => 'Specials'], ['season_number' => 1, 'name' => 'Season 1'], ['season_number' => 2, 'name' => 'Season 2'],
            ],
            'translations' => ['translations' => [['iso_639_1' => 'pt', 'iso_3166_1' => 'BR', 'data' => ['name' => 'Frieren e a Jornada para o Além', 'overview' => 'Uma maga elfa.']]]],
        ];
    }

    private static function season(int $number, string $airDate, array $extra = []): array
    {
        return [
            'season_number' => $number, 'name' => "Season {$number}", 'air_date' => $airDate, 'overview' => '', 'poster_path' => "/s{$number}.jpg",
            'vote_average' => 9.0, 'episodes' => [['air_date' => $airDate], ['air_date' => '2024-03-22']], 'translations' => ['translations' => []], ...$extra,
        ];
    }

    public function test_ids_juntam_tipo_serie_e_temporada(): void
    {
        $this->assertSame(209867012, TmdbId::season(209867, 1));
        $this->assertSame(['type' => 'tv', 'id' => 209867, 'season' => 1], TmdbId::decode(209867012));
        $this->assertSame(['type' => 'movie', 'id' => 129], TmdbId::decode(TmdbId::movie(129)));
    }

    public function test_temporada_em_portugues_com_capa_da_temporada_e_situacao(): void
    {
        Http::fake([
            'api.themoviedb.org/3/tv/209867/season/1*' => Http::response(self::season(1, '2023-09-29')),
            'api.themoviedb.org/3/tv/209867/season/2*' => Http::response(self::season(2, '2026-01-16')),
            'api.themoviedb.org/3/tv/209867*' => Http::response(self::show()),
        ]);
        $client = app(TmdbClient::class);

        $first = $client->getAnimeById(TmdbId::season(209867, 1));
        $this->assertSame('Frieren e a Jornada para o Além', $first->title);
        $this->assertSame("Frieren: Beyond Journey's End", $first->titleEnglish);
        $this->assertSame(['TV', 'FINISHED', 'FALL', '2023-09-29', '2024-03-22', 2], [$first->type, $first->status, $first->season, $first->startDate, $first->endDate, $first->episodes]);
        $this->assertSame('Uma maga elfa.', $first->synopsisPtBr);
        $this->assertSame('https://image.tmdb.org/t/p/w500/s1.jpg', $first->images[0]['url']);
        $this->assertSame(['Action & Adventure'], array_column($first->genres, 'name'));

        $second = $client->getAnimeById(TmdbId::season(209867, 2));
        $this->assertSame(['Frieren e a Jornada para o Além: Temporada 2', 'RELEASING', null], [$second->title, $second->status, $second->synopsisPtBr]);
        $named = $client->mapSeason(['id' => 1, 'name' => 'Sword Art Online', 'seasons' => []], ['season_number' => 2, 'name' => 'Sword Art Online II', 'air_date' => '2014-07-05']);
        $this->assertSame('Sword Art Online II', $named->titleEnglish);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-token'));
    }

    public function test_relacoes_entre_temporadas_especiais_e_filmes(): void
    {
        Http::fake([
            'api.themoviedb.org/3/tv/209867*' => Http::response(self::show()),
            'query.wikidata.org/*' => Http::response(['results' => ['bindings' => [['movie' => ['value' => '777']]]]]),
        ]);
        $client = app(TmdbClient::class);

        $this->assertEqualsCanonicalizing([
            ['relation_type' => 'SEQUEL', 'external_id' => TmdbId::season(209867, 2)],
            ['relation_type' => 'SIDE_STORY', 'external_id' => TmdbId::season(209867, 0)],
            ['relation_type' => 'SIDE_STORY', 'external_id' => TmdbId::movie(777)],
        ], $client->getAnimeRelations(TmdbId::season(209867, 1)));
        $this->assertSame([['relation_type' => 'PARENT', 'external_id' => TmdbId::season(209867, 1)]], $client->getAnimeRelations(TmdbId::season(209867, 0)));
    }

    public function test_series_separadas_no_tmdb_se_ligam_pelo_wikidata(): void
    {
        Http::fake([
            'api.themoviedb.org/3/tv/1*' => Http::response(['id' => 1, 'seasons' => [['season_number' => 1], ['season_number' => 2]]]),
            'api.themoviedb.org/3/tv/2*' => Http::response(['id' => 2, 'seasons' => [['season_number' => 1]]]),
            'query.wikidata.org/*' => function ($request) {
                $query = urldecode($request->url());
                if (str_contains($query, 'P155')) {
                    return Http::response(['results' => ['bindings' => str_contains($query, '"2"') ? [['before' => ['value' => '1']]] : [['after' => ['value' => '2']]]]]);
                }

                return Http::response(['results' => ['bindings' => []]]);
            },
        ]);
        $client = app(TmdbClient::class);

        $this->assertContains(['relation_type' => 'SEQUEL', 'external_id' => TmdbId::season(2, 1)], $client->getAnimeRelations(TmdbId::season(1, 2)));
        $this->assertContains(['relation_type' => 'PREQUEL', 'external_id' => TmdbId::season(1, 2)], $client->getAnimeRelations(TmdbId::season(2, 1)));
    }

    public function test_filme_na_colecao_e_importacao_com_sinopse_em_portugues(): void
    {
        Http::fake([
            'api.themoviedb.org/3/movie/2*' => Http::response([
                'id' => 2, 'title' => 'Movie Two', 'original_title' => '映画2', 'original_language' => 'ja', 'release_date' => '2020-05-01', 'overview' => 'Second.',
                'vote_average' => 7.5, 'vote_count' => 50, 'belongs_to_collection' => ['id' => 9], 'genres' => [], 'keywords' => ['keywords' => []],
                'translations' => ['translations' => [['iso_639_1' => 'pt', 'iso_3166_1' => 'PT', 'data' => ['title' => 'Filme Dois', 'overview' => 'Segundo.']]]],
            ]),
            'api.themoviedb.org/3/collection/9*' => Http::response(['parts' => [
                ['id' => 3, 'release_date' => '2022-01-01'], ['id' => 1, 'release_date' => '2018-01-01'], ['id' => 2, 'release_date' => '2020-05-01'],
            ]]),
            'query.wikidata.org/*' => Http::response(['results' => ['bindings' => []]]),
        ]);
        $client = app(TmdbClient::class);

        $this->assertSame([
            ['relation_type' => 'PREQUEL', 'external_id' => TmdbId::movie(1)],
            ['relation_type' => 'SEQUEL', 'external_id' => TmdbId::movie(3)],
        ], $client->getAnimeRelations(TmdbId::movie(2)));

        $anime = app(AnimeService::class)->upsertAnime($client->getAnimeById(TmdbId::movie(2)));
        $this->assertSame(['Filme Dois', 'MOVIE', 'tmdb'], [$anime->title, $anime->type, $anime->source]);
        $this->assertDatabaseHas('descriptions', ['describable_id' => $anime->id, 'language' => 'pt-BR', 'origin' => 'provider', 'text' => 'Segundo.']);
        $this->assertDatabaseHas('descriptions', ['describable_id' => $anime->id, 'language' => 'en', 'text' => 'Second.']);
    }

    public function test_sinopse_em_portugues_revisada_nao_e_substituida(): void
    {
        Http::fake(['api.themoviedb.org/3/movie/2*' => Http::response([
            'id' => 2, 'title' => 'Movie Two', 'release_date' => '2020-05-01', 'overview' => 'Second.',
            'translations' => ['translations' => [['iso_639_1' => 'pt', 'iso_3166_1' => 'BR', 'data' => ['title' => 'Filme Dois', 'overview' => 'Do TMDB.']]]],
        ])]);
        $anime = Anime::factory()->create(['source' => 'tmdb', 'external_id' => TmdbId::movie(2)]);
        $anime->descriptions()->create(['origin' => 'favespace', 'language' => 'pt-BR', 'text' => 'Revisada.', 'status' => 'approved']);

        app(AnimeService::class)->upsertAnime(app(TmdbClient::class)->getAnimeById(TmdbId::movie(2)));

        $this->assertDatabaseHas('descriptions', ['describable_id' => $anime->id, 'language' => 'pt-BR', 'text' => 'Revisada.', 'status' => 'approved']);
        $this->assertDatabaseMissing('descriptions', ['describable_id' => $anime->id, 'text' => 'Do TMDB.']);
    }

    public function test_renova_so_os_dados_antigos_e_expoe_a_fonte(): void
    {
        Http::fake(['api.themoviedb.org/3/movie/2*' => Http::response(['id' => 2, 'title' => 'Novo título', 'release_date' => '2020-05-01'])]);
        $old = Anime::factory()->create(['source' => 'tmdb', 'external_id' => TmdbId::movie(2), 'title' => 'Antigo', 'updated_at' => now()->subDays(160)]);
        $fresh = Anime::factory()->create(['source' => 'tmdb', 'external_id' => TmdbId::movie(5), 'title' => 'Recente', 'updated_at' => now()->subDays(10)]);

        $this->artisan('catalog:refresh')->assertSuccessful();

        $this->assertSame('Novo título', $old->fresh()->title);
        $this->assertTrue($old->fresh()->updated_at->isToday());
        $this->assertSame('Recente', $fresh->fresh()->title);
        $this->getJson('/api/v1/public/catalog-source')->assertOk()->assertJsonPath('data.source', 'tmdb');
    }
}
