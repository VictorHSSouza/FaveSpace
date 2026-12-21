<?php

namespace Tests\Feature\AnimeList;

use App\Models\Anime;
use App\Models\AnimeListStatus;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnimeListStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_lista_status_em_ordem_estavel_e_permite_usar_id_no_cadastro(): void
    {
        $this->seed(AnimeListStatusSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('user');
        $ids = AnimeListStatus::query()->pluck('id', 'status');

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/anime/lists/statuses');

        $response->assertOk()->assertExactJson(['data' => [
            ['id' => $ids['Watching'], 'status' => 'Watching'],
            ['id' => $ids['Completed'], 'status' => 'Completed'],
            ['id' => $ids['Plan to Watch'], 'status' => 'Plan to Watch'],
            ['id' => $ids['Dropped'], 'status' => 'Dropped'],
            ['id' => $ids['On Hold'], 'status' => 'On Hold'],
        ]]);

        $anime = Anime::factory()->create();
        $statusId = $response->json('data.0.id');

        $this->postJson('/api/v1/anime/lists', [
            'franchise_id' => $anime->franchise_id,
            'status_id' => $statusId,
        ])->assertCreated()->assertJsonPath('data.status_id', $statusId);

        $this->assertDatabaseHas('franchise_lists', [
            'user_id' => $user->id,
            'franchise_id' => $anime->franchise_id,
            'status_id' => $statusId,
        ]);
    }

    public function test_retorna_colecao_vazia_quando_nao_existem_status(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/anime/lists/statuses')
            ->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_visitante_sem_autenticacao_recebe_401(): void
    {
        $this->getJson('/api/v1/anime/lists/statuses')->assertUnauthorized();
    }

    public function test_usuario_sem_permissao_de_leitura_de_listas_recebe_403(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('anime.import');

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/anime/lists/statuses')->assertForbidden();
    }

    public function test_conta_suspensa_recebe_403(): void
    {
        $user = User::factory()->create(['suspended_at' => now()]);
        $user->assignRole('user');

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/anime/lists/statuses')->assertForbidden();
    }

    public function test_leitura_tambem_espera_o_email_confirmado(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/anime/lists/statuses')
            ->assertForbidden()->assertJsonPath('code', 'EMAIL_UNVERIFIED');
    }
}
