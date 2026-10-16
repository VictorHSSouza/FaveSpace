<?php

namespace Tests\Feature\Character;

use App\Models\Character;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class CaracterSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_usuario_pode_pesquisar_personagens(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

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
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create();
        $response = $this->getJson('/api/v1/character/search?q=Luffy');

        $response->assertStatus(401);
    }


    public function test_usuario_nao_pode_pesquisar_personagens_inexistente(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create();
        $user->assignRole('user');

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/character/search?q=Luffy');

        $response->assertStatus(404);
        $response->assertJsonPath('message', 'No characters found.');
    }
}