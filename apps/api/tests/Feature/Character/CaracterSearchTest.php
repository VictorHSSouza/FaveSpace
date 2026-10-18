<?php

namespace Tests\Feature\Character;

use App\Models\Anime;
use App\Models\Character;
use App\Models\CharacterNickname;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CaracterSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_usuario_pode_pesquisar_personagens(): void
    {
        Character::factory()->create([
            'name' => 'Luffy',
            'external_id' => 1,
            'mal_id' => 1,
            'source' => 'jikan',
        ]);

        $user = User::factory()->create();
        $user->assignRole('user');

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/character/search?q=Luffy');

        $response->assertStatus(200);
        $response->assertJsonPath('data.data.0.name', 'Luffy');
    }

    public function test_usuario_nao_pode_pesquisar_personagens_sem_permissao(): void
    {
        $response = $this->getJson('/api/v1/character/search?q=Luffy');

        $response->assertStatus(401);
    }

    public function test_usuario_nao_pode_pesquisar_personagens_inexistente(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/character/search?q=Luffy');

        $response->assertStatus(404);
        $response->assertJsonPath('message', 'No characters found.');
    }

    public function test_search_por_nickname_gender_favourites_e_anime(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $anime = Anime::factory()->create([
            'title' => 'One Piece',
            'external_id' => 21,
            'mal_id' => 21,
        ]);

        $luffy = Character::factory()->create([
            'name' => 'Monkey D. Luffy',
            'external_id' => 1,
            'mal_id' => 1,
            'gender' => 'Male',
            'favourites' => 5000,
            'blood_type' => 'F',
        ]);
        CharacterNickname::create([
            'character_id' => $luffy->id,
            'nickname' => 'Straw Hat',
        ]);
        $luffy->animes()->attach($anime->id, ['role' => 'MAIN']);

        Character::factory()->create([
            'name' => 'Nami',
            'external_id' => 2,
            'mal_id' => 2,
            'gender' => 'Female',
            'favourites' => 100,
        ]);

        $byNick = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/character/search?q=Straw%20Hat');
        $byNick->assertStatus(200);
        $byNick->assertJsonPath('data.data.0.name', 'Monkey D. Luffy');

        $filtered = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/character/search?gender=Male&favourites_min=1000&anime_id='.$anime->id.'&role=MAIN&sort=favourites&order=desc');
        $filtered->assertStatus(200);
        $filtered->assertJsonCount(1, 'data.data');
        $filtered->assertJsonPath('data.data.0.name', 'Monkey D. Luffy');
    }
}