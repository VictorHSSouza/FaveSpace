<?php

namespace Tests\Feature\Character;

use App\Models\Anime;
use App\Models\Character;
use App\Models\CharacterImport;
use App\Services\AniListClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AniListCharacterImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_characters_page_mapeia_campos_enriquecidos(): void
    {
        Http::fake([
            'https://graphql.anilist.co' => Http::response([
                'data' => [
                    'Media' => [
                        'characters' => [
                            'pageInfo' => ['hasNextPage' => false],
                            'edges' => [
                                [
                                    'role' => 'MAIN',
                                    'node' => [
                                        'id' => 123,
                                        'name' => [
                                            'full' => 'Monkey D. Luffy',
                                            'native' => 'モンキー・D・ルフィ',
                                            'alternative' => ['Luffy', 'Straw Hat'],
                                        ],
                                        'image' => ['large' => 'https://example.com/luffy.jpg'],
                                        'description' => '<i>Pirate</i>',
                                        'gender' => 'Male',
                                        'dateOfBirth' => ['year' => null, 'month' => 5, 'day' => 5],
                                        'age' => '19',
                                        'bloodType' => 'F',
                                        'siteUrl' => 'https://anilist.co/character/123',
                                        'favourites' => 50000,
                                    ],
                                    'voiceActors' => [],
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $result = app(AniListClient::class)->getCharactersPage(1);
        $characters = $result['characters'];

        $this->assertFalse($result['has_next_page']);
        $this->assertCount(1, $characters);
        $character = $characters[0];

        $this->assertSame(123, $character->externalId);
        $this->assertSame('Monkey D. Luffy', $character->name);
        $this->assertSame('モンキー・D・ルフィ', $character->nameKanji);
        $this->assertSame('Pirate', $character->about);
        $this->assertSame(['Luffy', 'Straw Hat'], $character->nicknames);
        $this->assertSame('Male', $character->gender);
        $this->assertSame('19', $character->age);
        $this->assertSame('F', $character->bloodType);
        $this->assertSame(50000, $character->favourites);
        $this->assertSame('https://anilist.co/character/123', $character->url);
        $this->assertNull($character->birthDate);
    }

    public function test_import_characters_persiste_novos_campos(): void
    {
        config(['services.anime.provider' => 'anilist']);

        Anime::factory()->create([
            'source' => 'anilist',
            'external_id' => 1,
            'mal_id' => null,
            'title' => 'One Piece',
        ]);

        Http::fake([
            'https://graphql.anilist.co' => Http::response([
                'data' => [
                    'Media' => [
                        'characters' => [
                            'pageInfo' => ['hasNextPage' => false],
                            'edges' => [
                                [
                                    'role' => 'MAIN',
                                    'node' => [
                                        'id' => 456,
                                        'name' => [
                                            'full' => 'Nami',
                                            'native' => 'ナミ',
                                            'alternative' => ['Cat Burglar'],
                                        ],
                                        'image' => ['large' => 'https://example.com/nami.jpg'],
                                        'description' => 'Navigator',
                                        'gender' => 'Female',
                                        'dateOfBirth' => ['year' => 1998, 'month' => 7, 'day' => 3],
                                        'age' => '20',
                                        'bloodType' => 'X',
                                        'siteUrl' => 'https://anilist.co/character/456',
                                        'favourites' => 12000,
                                    ],
                                    'voiceActors' => [
                                        [
                                            'id' => 99,
                                            'name' => ['full' => 'Okamura Akemi'],
                                            'languageV2' => 'Japanese',
                                            'image' => ['large' => 'https://example.com/va.jpg'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $imported = app(\App\Services\CharacterService::class)->importCharacters(1);

        $this->assertSame(1, $imported);

        $this->assertDatabaseHas('characters', [
            'source' => 'anilist',
            'external_id' => 456,
            'name' => 'Nami',
            'gender' => 'Female',
            'age' => '20',
            'blood_type' => 'X',
            'favourites' => 12000,
            'url' => 'https://anilist.co/character/456',
        ]);

        $character = Character::where('external_id', 456)->first();
        $this->assertNotNull($character);
        $this->assertSame('1998-07-03', $character->birth_date?->toDateString());
        $this->assertTrue(
            $character->characterNicknames()->where('nickname', 'Cat Burglar')->exists()
        );
    }

    public function test_get_characters_page_respeita_pagina(): void
    {
        $edge = fn (int $id) => [
            'role' => 'SUPPORTING',
            'node' => [
                'id' => $id,
                'name' => [
                    'full' => "Character {$id}",
                    'native' => null,
                    'alternative' => [],
                ],
                'image' => ['large' => null],
                'description' => null,
                'gender' => null,
                'dateOfBirth' => null,
                'age' => null,
                'bloodType' => null,
                'siteUrl' => null,
                'favourites' => null,
            ],
            'voiceActors' => [],
        ];

        Http::fake([
            'https://graphql.anilist.co' => Http::response([
                'data' => [
                    'Media' => [
                        'characters' => [
                            'pageInfo' => ['hasNextPage' => true],
                            'edges' => [$edge(26)],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $result = app(AniListClient::class)->getCharactersPage(21, 2);

        $this->assertTrue($result['has_next_page']);
        $this->assertCount(1, $result['characters']);
        $this->assertSame(26, $result['characters'][0]->externalId);

        Http::assertSent(fn ($request) => ($request->data()['variables']['page'] ?? null) === 2);
    }

    public function test_artisan_character_import_continua_pagina_do_mesmo_anime(): void
    {
        config(['services.anime.provider' => 'anilist']);

        $anime = Anime::factory()->create([
            'source' => 'anilist',
            'external_id' => 21,
            'title' => 'ONE PIECE',
        ]);

        CharacterImport::create([
            'name' => 'anilist',
            'last_imported' => 0,
            'last_character_page' => 1,
        ]);

        Http::fake([
            'https://graphql.anilist.co' => Http::response([
                'data' => [
                    'Media' => [
                        'characters' => [
                            'pageInfo' => ['hasNextPage' => true],
                            'edges' => [
                                [
                                    'role' => 'SUPPORTING',
                                    'node' => [
                                        'id' => 900,
                                        'name' => [
                                            'full' => 'Extra',
                                            'native' => null,
                                            'alternative' => [],
                                        ],
                                        'image' => ['large' => null],
                                        'description' => null,
                                        'gender' => null,
                                        'dateOfBirth' => null,
                                        'age' => null,
                                        'bloodType' => null,
                                        'siteUrl' => null,
                                        'favourites' => null,
                                    ],
                                    'voiceActors' => [],
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('character:import')->assertExitCode(0);

        $this->assertDatabaseHas('characters', [
            'source' => 'anilist',
            'external_id' => 900,
        ]);

        $this->assertDatabaseHas('character_imports', [
            'name' => 'anilist',
            'last_imported' => 0,
            'last_character_page' => 2,
        ]);

        Http::assertSent(fn ($request) => ($request->data()['variables']['page'] ?? null) === 2);
        $this->assertSame($anime->id, Anime::where('external_id', 21)->value('id'));
    }

    public function test_artisan_character_import_trata_429_sem_perder_progresso(): void
    {
        config(['services.anime.provider' => 'anilist']);

        Anime::factory()->create([
            'source' => 'anilist',
            'external_id' => 21,
            'title' => 'ONE PIECE',
        ]);

        CharacterImport::create([
            'name' => 'anilist',
            'last_imported' => 0,
            'last_character_page' => 3,
        ]);

        Http::fake([
            'https://graphql.anilist.co' => Http::response([
                'errors' => [
                    ['message' => 'Too Many Requests.', 'status' => 429],
                ],
            ], 429),
        ]);

        $this->artisan('character:import')->assertExitCode(0);

        $this->assertDatabaseHas('character_imports', [
            'name' => 'anilist',
            'last_imported' => 0,
            'last_character_page' => 3,
        ]);
    }
}
