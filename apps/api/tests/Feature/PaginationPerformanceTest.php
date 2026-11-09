<?php

namespace Tests\Feature;

use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PaginationPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_historico_embutido_e_limitado_e_historico_completo_e_paginado(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id]);
        foreach (range(1, 27) as $number) {
            $list->reviews()->create(['review' => 'Review '.$number, 'is_public' => true]);
        }
        $this->actingAs($owner, 'sanctum')->getJson("/api/v1/anime/lists/{$list->id}")->assertOk()->assertJsonCount(10, 'data.reviews');
        $this->getJson("/api/v1/anime/lists/{$list->id}/history/reviews")->assertOk()->assertJsonCount(25, 'data')->assertJsonPath('total', 27);
        $this->getJson("/api/v1/anime/lists/{$list->id}/history/reviews?page=2")->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_following_e_paginado_com_ordem_estavel(): void
    {
        $owner = User::factory()->create();
        $users = User::factory()->count(26)->create();
        $owner->following()->attach($users->modelKeys());
        $this->actingAs($owner, 'sanctum')->getJson("/api/v1/users/{$owner->id}/following")->assertOk()->assertJsonCount(25, 'data')->assertJsonPath('meta.total', 26);
        $this->getJson("/api/v1/users/{$owner->id}/following?page=2")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $users->last()->id);
    }

    public function test_resumo_de_franquias_nao_adiciona_consultas_por_item(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
        $user = User::factory()->create();
        $user->assignRole('user');
        Franchise::factory()->create();
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/anime/franchises')->assertOk();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/v1/anime/franchises')->assertOk();
        $singleCount = count(DB::getQueryLog());
        Franchise::factory()->count(4)->create();
        DB::flushQueryLog();
        $this->getJson('/api/v1/anime/franchises')->assertOk()->assertJsonCount(5, 'data')->assertJsonMissingPath('data.0.seasons');
        $this->assertLessThanOrEqual($singleCount + 1, count(DB::getQueryLog()), 'Query count should not grow for every franchise.');
        DB::disableQueryLog();
    }
}
