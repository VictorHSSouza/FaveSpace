<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\Character;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdultContentRestrictionTest extends TestCase
{
    use RefreshDatabase;

    public function test_conteudo_adulto_nao_e_acessivel_por_id_relacoes_listas_ou_feed(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
        $user = User::factory()->create();
        $user->assignRole('user');
        $adult = Anime::factory()->create(['is_adult' => true]);
        $safe = Anime::factory()->create(['is_adult' => false]);
        $safe->relatedAnimes()->attach($adult->id, ['relation_type' => 'OTHER']);
        $list = FranchiseList::factory()->public()->create(['user_id' => $user->id, 'franchise_id' => $adult->franchise_id]);
        $character = Character::factory()->create(['source' => 'jikan']);
        $adult->characters()->attach($character->id);
        $follower = User::factory()->create();
        $follower->following()->attach($user->id);

        $this->actingAs($user, 'sanctum');
        $this->getJson("/api/v1/anime/{$adult->id}")->assertNotFound();
        $this->getJson("/api/v1/anime/franchises/{$adult->franchise_id}")->assertNotFound();
        $this->getJson("/api/v1/anime/lists/{$list->id}")->assertNotFound();
        $this->getJson("/api/v1/character/{$character->id}")->assertNotFound();
        $this->getJson('/api/v1/anime/all')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/anime/{$safe->id}")->assertOk()->assertJsonCount(0, 'data.relations');
        $this->getJson('/api/v1/anime/lists')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/anime/lists', ['franchise_id' => $adult->franchise_id])->assertNotFound();
        $this->actingAs($follower, 'sanctum')->getJson('/api/v1/feed')->assertOk()->assertJsonCount(0, 'data');
    }
}
