<?php

namespace Tests\Feature\Anime;

use App\Models\AnimeImport;
use App\Services\AniListClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AniListClientTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_anime_page_mapeia_external_id_e_mal_id(): void
    {
        Http::fake([
            'https://graphql.anilist.co' => Http::response([
                'data' => [
                    'Page' => [
                        'media' => [
                            [
                                'id' => 500,
                                'idMal' => 21,
                                'title' => [
                                    'romaji' => 'One Piece',
                                    'english' => 'One Piece',
                                    'native' => 'ワンピース',
                                ],
                                'format' => 'TV',
                                'episodes' => 1000,
                                'status' => 'RELEASING',
                                'averageScore' => 87,
                                'description' => '<i>Pirates</i>',
                                'coverImage' => ['large' => 'https://example.com/op.jpg'],
                                'genres' => ['Action', 'Adventure'],
                            ],
                            [
                                'id' => 501,
                                'idMal' => null,
                                'title' => [
                                    'romaji' => 'Only AniList',
                                    'english' => null,
                                    'native' => null,
                                ],
                                'format' => 'TV',
                                'episodes' => 12,
                                'status' => 'FINISHED',
                                'averageScore' => 70,
                                'description' => 'No MAL link',
                                'coverImage' => ['large' => null],
                                'genres' => [],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $client = app(AniListClient::class);
        $animes = $client->getAnimePage(1, 2, year: 1999);

        $this->assertCount(2, $animes);
        $this->assertSame(500, $animes[0]->externalId);
        $this->assertSame(21, $animes[0]->malId);
        $this->assertSame('anilist', $animes[0]->source);
        $this->assertSame(8.7, $animes[0]->score);
        $this->assertSame('Pirates', $animes[0]->synopsis);

        $this->assertSame(501, $animes[1]->externalId);
        $this->assertNull($animes[1]->malId);

        Http::assertSent(function ($request) {
            $body = $request->data();

            return ($body['variables']['greater'] ?? null) === 19990101
                && ($body['variables']['lesser'] ?? null) === 20000101
                && ($body['variables']['perPage'] ?? null) === 2
                && str_contains($body['query'] ?? '', 'startDate_greater');
        });
    }

    public function test_import_anilist_persiste_external_id_e_mal_id(): void
    {
        config(['services.anime.provider' => 'anilist']);

        Http::fake([
            'https://graphql.anilist.co' => Http::response([
                'data' => [
                    'Page' => [
                        'media' => [
                            [
                                'id' => 777,
                                'idMal' => 21,
                                'title' => [
                                    'romaji' => 'One Piece',
                                    'english' => 'One Piece',
                                    'native' => null,
                                ],
                                'format' => 'TV',
                                'episodes' => 1000,
                                'status' => 'RELEASING',
                                'averageScore' => 90,
                                'description' => 'Desc',
                                'coverImage' => ['large' => 'https://example.com/op.jpg'],
                                'genres' => ['Action'],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('anime:import')->assertExitCode(0);

        $this->assertDatabaseHas('animes', [
            'source' => 'anilist',
            'external_id' => 777,
            'mal_id' => 21,
            'title' => 'One Piece',
        ]);

        $this->assertDatabaseHas('anime_imports', [
            'name' => 'anilist',
            'cursor_year' => 1917,
            'last_page' => 1,
        ]);
    }

    public function test_import_anilist_avanca_ano_quando_pagina_vazia(): void
    {
        config(['services.anime.provider' => 'anilist']);

        AnimeImport::create([
            'name' => 'anilist',
            'last_page' => 2,
            'cursor_year' => 1917,
        ]);

        Http::fake([
            'https://graphql.anilist.co' => Http::sequence()
                ->push(['data' => ['Page' => ['media' => []]]], 200)
                ->push([
                    'data' => [
                        'Page' => [
                            'media' => [
                                [
                                    'id' => 9001,
                                    'idMal' => null,
                                    'title' => [
                                        'romaji' => 'Next Year Anime',
                                        'english' => null,
                                        'native' => null,
                                    ],
                                    'format' => 'TV',
                                    'episodes' => 12,
                                    'status' => 'FINISHED',
                                    'averageScore' => 80,
                                    'description' => 'Next',
                                    'coverImage' => ['large' => null],
                                    'genres' => [],
                                ],
                            ],
                        ],
                    ],
                ], 200),
        ]);

        $this->artisan('anime:import')->assertExitCode(0);

        $this->assertDatabaseHas('animes', [
            'source' => 'anilist',
            'external_id' => 9001,
            'title' => 'Next Year Anime',
        ]);

        $this->assertDatabaseHas('anime_imports', [
            'name' => 'anilist',
            'cursor_year' => 1918,
            'last_page' => 1,
        ]);
    }
}
