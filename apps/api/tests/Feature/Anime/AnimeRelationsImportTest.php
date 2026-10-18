<?php

namespace Tests\Feature\Anime;

use App\Models\Anime;
use App\Models\AnimeRelationImport;
use App\Models\User;
use App\Services\AniListClient;
use App\Services\AnimeService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AnimeRelationsImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_relations_cria_relacionado_ausente_e_vincula(): void
    {
        config(['services.anime.provider' => 'anilist']);

        Anime::factory()->create([
            'source' => 'anilist',
            'external_id' => 1,
            'title' => 'Cowboy Bebop',
        ]);

        Http::fake([
            'https://graphql.anilist.co' => function ($request) {
                $body = $request->data();
                $query = $body['query'] ?? '';

                if (str_contains($query, 'relations')) {
                    return Http::response([
                        'data' => [
                            'Media' => [
                                'relations' => [
                                    'edges' => [
                                        [
                                            'relationType' => 'SEQUEL',
                                            'node' => [
                                                'id' => 5,
                                                'type' => 'ANIME',
                                            ],
                                        ],
                                        [
                                            'relationType' => 'ADAPTATION',
                                            'node' => [
                                                'id' => 999,
                                                'type' => 'MANGA',
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ], 200);
                }

                return Http::response([
                    'data' => [
                        'Media' => $this->anilistMedia([
                            'id' => 5,
                            'title' => [
                                'romaji' => 'Cowboy Bebop: Tengoku no Tobira',
                                'english' => 'Cowboy Bebop: The Movie',
                                'native' => null,
                            ],
                        ]),
                    ],
                ], 200);
            },
        ]);

        $result = app(AnimeService::class)->importAnimeRelations(1);

        $this->assertSame(1, $result['linked']);
        $this->assertSame(1, $result['created']);

        $this->assertDatabaseHas('animes', [
            'source' => 'anilist',
            'external_id' => 5,
            'title' => 'Cowboy Bebop: Tengoku no Tobira',
        ]);

        $origin = Anime::where('external_id', 1)->first();
        $related = Anime::where('external_id', 5)->first();

        $this->assertTrue(
            $origin->relatedAnimes()
                ->where('animes.id', $related->id)
                ->wherePivot('relation_type', 'SEQUEL')
                ->exists()
        );

        $this->assertDatabaseMissing('animes', [
            'external_id' => 999,
        ]);
    }

    public function test_import_relations_so_vincula_quando_ja_existe(): void
    {
        config(['services.anime.provider' => 'anilist']);

        Anime::factory()->create([
            'source' => 'anilist',
            'external_id' => 1,
            'title' => 'Origin',
        ]);
        Anime::factory()->create([
            'source' => 'anilist',
            'external_id' => 5,
            'title' => 'Sequel Already Here',
        ]);

        Http::fake([
            'https://graphql.anilist.co' => Http::response([
                'data' => [
                    'Media' => [
                        'relations' => [
                            'edges' => [
                                [
                                    'relationType' => 'SEQUEL',
                                    'node' => [
                                        'id' => 5,
                                        'type' => 'ANIME',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $before = Anime::count();
        $result = app(AnimeService::class)->importAnimeRelations(1);

        $this->assertSame(1, $result['linked']);
        $this->assertSame(0, $result['created']);
        $this->assertSame($before, Anime::count());
        Http::assertSentCount(1);
    }

    public function test_artisan_import_relations_avanca_cursor(): void
    {
        config(['services.anime.provider' => 'anilist']);

        $anime = Anime::factory()->create([
            'source' => 'anilist',
            'external_id' => 21,
            'title' => 'ONE PIECE',
        ]);

        Http::fake([
            'https://graphql.anilist.co' => Http::response([
                'data' => [
                    'Media' => [
                        'relations' => [
                            'edges' => [],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('anime:import-relations')->assertExitCode(0);

        $this->assertDatabaseHas('anime_relation_imports', [
            'name' => 'anilist',
            'last_imported' => $anime->id,
        ]);
    }

    public function test_artisan_import_relations_429_nao_avanca_cursor(): void
    {
        config(['services.anime.provider' => 'anilist']);

        Anime::factory()->create([
            'source' => 'anilist',
            'external_id' => 21,
            'title' => 'ONE PIECE',
        ]);

        AnimeRelationImport::create([
            'name' => 'anilist',
            'last_imported' => 0,
        ]);

        Http::fake([
            'https://graphql.anilist.co' => Http::response([
                'errors' => [
                    ['message' => 'Too Many Requests.', 'status' => 429],
                ],
            ], 429),
        ]);

        $this->artisan('anime:import-relations')->assertExitCode(0);

        $this->assertDatabaseHas('anime_relation_imports', [
            'name' => 'anilist',
            'last_imported' => 0,
        ]);
    }

    public function test_show_retorna_relations(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'anilist']);

        $origin = Anime::factory()->create([
            'source' => 'anilist',
            'external_id' => 1,
            'title' => 'Origin',
        ]);
        $sequel = Anime::factory()->create([
            'source' => 'anilist',
            'external_id' => 2,
            'title' => 'Sequel',
        ]);
        $origin->relatedAnimes()->attach($sequel->id, ['relation_type' => 'SEQUEL']);

        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/anime/{$origin->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.relations.0.type', 'SEQUEL')
            ->assertJsonPath('data.relations.0.anime.id', $sequel->id)
            ->assertJsonPath('data.relations.0.anime.title', 'Sequel');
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
            'format' => 'MOVIE',
            'episodes' => 1,
            'status' => 'FINISHED',
            'averageScore' => 80,
            'popularity' => 100,
            'description' => 'Desc',
            'season' => null,
            'seasonYear' => null,
            'startDate' => ['year' => 2001, 'month' => 9, 'day' => 1],
            'endDate' => null,
            'isAdult' => false,
            'coverImage' => ['large' => 'https://example.com/cover.jpg'],
            'bannerImage' => null,
            'genres' => [],
            'studios' => ['edges' => []],
            'tags' => [],
            'staff' => ['edges' => []],
        ], $overrides);
    }
}
