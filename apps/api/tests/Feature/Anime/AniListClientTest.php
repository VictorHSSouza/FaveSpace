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

    public function test_get_anime_page_mapeia_campos_enriquecidos(): void
    {
        Http::fake([
            'https://graphql.anilist.co' => Http::response([
                'data' => [
                    'Page' => [
                        'media' => [
                            $this->anilistMedia([
                                'id' => 500,
                                'idMal' => 21,
                                'title' => [
                                    'romaji' => 'One Piece',
                                    'english' => 'One Piece',
                                    'native' => 'ワンピース',
                                ],
                                'averageScore' => 87,
                                'description' => '<i>Pirates</i>',
                                'genres' => ['Action', 'Adventure'],
                            ]),
                            $this->anilistMedia([
                                'id' => 501,
                                'idMal' => null,
                                'startDate' => ['year' => 2027, 'month' => null, 'day' => null],
                                'title' => [
                                    'romaji' => 'Only AniList',
                                    'english' => null,
                                    'native' => null,
                                ],
                                'averageScore' => 70,
                                'description' => 'No MAL link',
                                'coverImage' => ['large' => null],
                                'bannerImage' => null,
                                'genres' => [],
                                'studios' => ['edges' => []],
                                'tags' => [],
                                'staff' => ['edges' => []],
                            ]),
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
        $this->assertSame('FALL', $animes[0]->season);
        $this->assertSame(1999, $animes[0]->seasonYear);
        $this->assertSame('1999-10-20', $animes[0]->startDate);
        $this->assertSame('day', $animes[0]->startDatePrecision);
        $this->assertSame(1000, $animes[0]->popularity);
        $this->assertFalse($animes[0]->isAdult);
        $this->assertSame('cover', $animes[0]->images[0]['type']);
        $this->assertSame('banner', $animes[0]->images[1]['type']);
        $this->assertSame('MAPPA', $animes[0]->studios[0]['name']);
        $this->assertTrue($animes[0]->studios[0]['is_main']);
        $this->assertSame('Pirates', $animes[0]->tags[0]['name']);
        $this->assertSame(80, $animes[0]->tags[0]['rank']);
        $this->assertSame('Director', $animes[0]->staff[0]['role']);

        $this->assertSame(501, $animes[1]->externalId);
        $this->assertNull($animes[1]->malId);
        // Só o ano conhecido: a data vira 1º de janeiro, e a precisão diz que o dia não é real.
        $this->assertSame(['2027-01-01', 'year'], [$animes[1]->startDate, $animes[1]->startDatePrecision]);

        Http::assertSent(function ($request) {
            $body = $request->data();

            return ($body['variables']['greater'] ?? null) === 19990101
                && ($body['variables']['lesser'] ?? null) === 20000101
                && ($body['variables']['perPage'] ?? null) === 2
                && str_contains($body['query'] ?? '', 'startDate_greater')
                && str_contains($body['query'] ?? '', 'studios')
                && str_contains($body['query'] ?? '', 'tags')
                && str_contains($body['query'] ?? '', 'staff');
        });
    }

    public function test_import_anilist_persiste_enrichment(): void
    {
        config(['services.anime.provider' => 'anilist']);

        Http::fake([
            'https://graphql.anilist.co' => Http::response([
                'data' => [
                    'Page' => [
                        'media' => [
                            $this->anilistMedia([
                                'id' => 777,
                                'idMal' => 21,
                                'title' => [
                                    'romaji' => 'One Piece',
                                    'english' => 'One Piece',
                                    'native' => null,
                                ],
                                'averageScore' => 90,
                                'description' => 'Desc',
                                'genres' => ['Action'],
                            ]),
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
            'season' => 'FALL',
            'season_year' => 1999,
            'popularity' => 1000,
            'is_adult' => false,
        ]);

        $this->assertDatabaseHas('anime_images', [
            'type' => 'cover',
            'image_url' => 'https://example.com/op.jpg',
        ]);

        $this->assertDatabaseHas('anime_images', [
            'type' => 'banner',
            'image_url' => 'https://example.com/banner.jpg',
        ]);

        $this->assertDatabaseHas('studios', [
            'source' => 'anilist',
            'external_id' => 11,
            'name' => 'MAPPA',
        ]);

        $this->assertDatabaseHas('tags', [
            'source' => 'anilist',
            'external_id' => 22,
            'name' => 'Pirates',
        ]);

        $this->assertDatabaseHas('staffs', [
            'source' => 'anilist',
            'external_id' => 33,
            'name' => 'Oda',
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
                                $this->anilistMedia([
                                    'id' => 9001,
                                    'idMal' => null,
                                    'title' => [
                                        'romaji' => 'Next Year Anime',
                                        'english' => null,
                                        'native' => null,
                                    ],
                                    'averageScore' => 80,
                                    'description' => 'Next',
                                    'coverImage' => ['large' => null],
                                    'bannerImage' => null,
                                    'genres' => [],
                                    'studios' => ['edges' => []],
                                    'tags' => [],
                                    'staff' => ['edges' => []],
                                ]),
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

    public function test_get_anime_page_por_status_envia_filtro_status(): void
    {
        Http::fake([
            'https://graphql.anilist.co' => Http::response([
                'data' => [
                    'Page' => [
                        'media' => [
                            $this->anilistMedia([
                                'id' => 42,
                                'status' => 'NOT_YET_RELEASED',
                                'startDate' => ['year' => null, 'month' => null, 'day' => null],
                                'season' => null,
                                'seasonYear' => null,
                            ]),
                        ],
                    ],
                ],
            ], 200),
        ]);

        $animes = app(AniListClient::class)->getAnimePage(1, 10, status: 'NOT_YET_RELEASED');

        $this->assertCount(1, $animes);
        $this->assertSame(42, $animes[0]->externalId);

        Http::assertSent(function ($request) {
            $body = $request->data();

            return ($body['variables']['status'] ?? null) === 'NOT_YET_RELEASED'
                && str_contains($body['query'] ?? '', 'status: $status')
                && ! str_contains($body['query'] ?? '', 'startDate_greater');
        });
    }

    public function test_import_anilist_inicia_passe_por_status_apos_anos(): void
    {
        config(['services.anime.provider' => 'anilist']);

        AnimeImport::create([
            'name' => 'anilist',
            'last_page' => 0,
            'cursor_year' => (int) date('Y') + 2,
            'cursor_phase' => 'year',
        ]);

        Http::fake([
            'https://graphql.anilist.co' => Http::response([
                'data' => [
                    'Page' => [
                        'media' => [
                            $this->anilistMedia([
                                'id' => 88001,
                                'title' => [
                                    'romaji' => 'TBA Anime',
                                    'english' => null,
                                    'native' => null,
                                ],
                                'status' => 'NOT_YET_RELEASED',
                                'startDate' => ['year' => null, 'month' => null, 'day' => null],
                                'season' => null,
                                'seasonYear' => null,
                                'genres' => [],
                                'studios' => ['edges' => []],
                                'tags' => [],
                                'staff' => ['edges' => []],
                                'coverImage' => ['large' => null],
                                'bannerImage' => null,
                            ]),
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('anime:import')->assertExitCode(0);

        $this->assertDatabaseHas('animes', [
            'source' => 'anilist',
            'external_id' => 88001,
            'title' => 'TBA Anime',
        ]);

        $this->assertDatabaseHas('anime_imports', [
            'name' => 'anilist',
            'cursor_phase' => 'status',
            'cursor_status' => 'NOT_YET_RELEASED',
            'last_page' => 1,
        ]);

        Http::assertSent(function ($request) {
            $body = $request->data();

            return ($body['variables']['status'] ?? null) === 'NOT_YET_RELEASED';
        });
    }

    public function test_import_anilist_avanca_status_quando_pagina_vazia(): void
    {
        config(['services.anime.provider' => 'anilist']);

        AnimeImport::create([
            'name' => 'anilist',
            'last_page' => 3,
            'cursor_phase' => 'status',
            'cursor_status' => 'NOT_YET_RELEASED',
        ]);

        Http::fake([
            'https://graphql.anilist.co' => Http::sequence()
                ->push(['data' => ['Page' => ['media' => []]]], 200)
                ->push([
                    'data' => [
                        'Page' => [
                            'media' => [
                                $this->anilistMedia([
                                    'id' => 88002,
                                    'title' => [
                                        'romaji' => 'Cancelled Show',
                                        'english' => null,
                                        'native' => null,
                                    ],
                                    'status' => 'CANCELLED',
                                    'genres' => [],
                                    'studios' => ['edges' => []],
                                    'tags' => [],
                                    'staff' => ['edges' => []],
                                    'coverImage' => ['large' => null],
                                    'bannerImage' => null,
                                ]),
                            ],
                        ],
                    ],
                ], 200),
        ]);

        $this->artisan('anime:import')->assertExitCode(0);

        $this->assertDatabaseHas('animes', [
            'source' => 'anilist',
            'external_id' => 88002,
            'title' => 'Cancelled Show',
        ]);

        $this->assertDatabaseHas('anime_imports', [
            'name' => 'anilist',
            'cursor_phase' => 'status',
            'cursor_status' => 'CANCELLED',
            'last_page' => 1,
        ]);
    }

    private function anilistMedia(array $overrides = []): array
    {
        return array_replace_recursive([
            'id' => 1,
            'idMal' => 1,
            'title' => [
                'romaji' => 'Title',
                'english' => null,
                'native' => null,
            ],
            'format' => 'TV',
            'episodes' => 12,
            'status' => 'FINISHED',
            'averageScore' => 80,
            'popularity' => 1000,
            'description' => 'Desc',
            'season' => 'FALL',
            'seasonYear' => 1999,
            'startDate' => ['year' => 1999, 'month' => 10, 'day' => 20],
            'endDate' => ['year' => 2000, 'month' => 3, 'day' => 1],
            'isAdult' => false,
            'coverImage' => ['large' => 'https://example.com/op.jpg'],
            'bannerImage' => 'https://example.com/banner.jpg',
            'genres' => [],
            'studios' => [
                'edges' => [
                    [
                        'isMain' => true,
                        'node' => [
                            'id' => 11,
                            'name' => 'MAPPA',
                            'isAnimationStudio' => true,
                            'siteUrl' => 'https://example.com/mappa',
                        ],
                    ],
                ],
            ],
            'tags' => [
                [
                    'id' => 22,
                    'name' => 'Pirates',
                    'description' => 'About pirates',
                    'category' => 'Theme',
                    'rank' => 80,
                    'isGeneralSpoiler' => false,
                    'isMediaSpoiler' => false,
                    'isAdult' => false,
                ],
            ],
            'staff' => [
                'edges' => [
                    [
                        'role' => 'Director',
                        'node' => [
                            'id' => 33,
                            'name' => ['full' => 'Oda'],
                            'image' => ['large' => 'https://example.com/oda.jpg'],
                        ],
                    ],
                ],
            ],
        ], $overrides);
    }
}
