<?php

namespace Tests\Feature\Catalog;

use App\Exceptions\AnimeProviderException;
use App\Services\AnimeService;
use App\Services\MyAnimeListClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MyAnimeListClientTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anime.provider' => 'mal', 'services.myanimelist.client_id' => 'test-client']);
        Http::preventStrayRequests();
    }

    public static function frieren(array $extra = []): array
    {
        return [
            'id' => 52991, 'title' => 'Sousou no Frieren',
            'main_picture' => ['medium' => 'https://cdn.myanimelist.net/m.jpg', 'large' => 'https://cdn.myanimelist.net/l.jpg'],
            'alternative_titles' => ['en' => "Frieren: Beyond Journey's End", 'ja' => '葬送のフリーレン'],
            'start_date' => '2023-09-29', 'end_date' => '2024-03-22', 'synopsis' => 'An elf mage.', 'mean' => 9.3,
            'num_list_users' => 1200000, 'nsfw' => 'white', 'genres' => [['id' => 2, 'name' => 'Adventure']],
            'media_type' => 'tv', 'status' => 'finished_airing', 'num_episodes' => 28,
            'start_season' => ['year' => 2023, 'season' => 'fall'], 'studios' => [['id' => 11, 'name' => 'Madhouse']], 'rating' => 'pg_13',
            ...$extra,
        ];
    }

    public function test_normaliza_para_o_vocabulario_do_catalogo_e_envia_o_client_id(): void
    {
        Http::fake(['api.myanimelist.net/v2/anime/52991*' => Http::response(self::frieren())]);

        $anime = app(MyAnimeListClient::class)->getAnimeById(52991);

        $this->assertSame(['TV', 'FINISHED', 'FALL', 2023, '2023-09-29', 'day', 9.3, 28, 52991], [
            $anime->type, $anime->status, $anime->season, $anime->seasonYear, $anime->startDate, $anime->startDatePrecision, $anime->score, $anime->episodes, $anime->malId,
        ]);
        $this->assertSame("Frieren: Beyond Journey's End", $anime->titleEnglish);
        $this->assertFalse($anime->isAdult);
        $this->assertSame('https://cdn.myanimelist.net/l.jpg', $anime->images[0]['url']);
        Http::assertSent(fn ($request) => $request->hasHeader('X-MAL-CLIENT-ID', 'test-client'));
    }

    public function test_relacoes_datas_parciais_e_conteudo_adulto(): void
    {
        Http::fake([
            'api.myanimelist.net/v2/anime/1?fields=related_anime' => Http::response(['related_anime' => [
                ['node' => ['id' => 2], 'relation_type' => 'sequel'],
                ['node' => ['id' => 3], 'relation_type' => 'alternative_version'],
                ['node' => ['id' => 4], 'relation_type' => 'full_story'],
            ]]),
        ]);
        $client = app(MyAnimeListClient::class);

        $this->assertSame([
            ['relation_type' => 'SEQUEL', 'external_id' => 2],
            ['relation_type' => 'ALTERNATIVE', 'external_id' => 3],
            ['relation_type' => 'PARENT', 'external_id' => 4],
        ], $client->getAnimeRelations(1));

        $partial = $client->mapAnime(self::frieren(['start_date' => '2001-04', 'rating' => 'rx', 'media_type' => 'tv_special']));
        $this->assertSame(['2001-04-01', 'month', true, 'SPECIAL'], [$partial->startDate, $partial->startDatePrecision, $partial->isAdult, $partial->type]);
    }

    public function test_importa_pela_pagina_de_popularidade(): void
    {
        Http::fake(['api.myanimelist.net/v2/anime/ranking*' => Http::response(['data' => [['node' => self::frieren()]]])]);

        $this->assertSame(1, app(AnimeService::class)->importPageAnime(page: 3, limit: 10));

        $this->assertDatabaseHas('animes', ['source' => 'mal', 'external_id' => 52991, 'type' => 'TV', 'mal_id' => 52991]);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'offset=20') && str_contains($request->url(), 'ranking_type=bypopularity'));
    }

    public function test_sem_client_id_nao_chama_a_api(): void
    {
        config(['services.myanimelist.client_id' => null]);

        $this->expectException(AnimeProviderException::class);
        app(MyAnimeListClient::class)->getAnimeById(1);
    }
}
