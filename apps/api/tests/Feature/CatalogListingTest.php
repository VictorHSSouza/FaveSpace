<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\Character;
use App\Models\FranchiseList;
use App\Models\Genre;
use App\Models\User;
use App\Services\FilterOptions;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogListingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_personagem_so_de_anime_adulto_sai_da_lista_mesmo_antes_da_marca_ser_atualizada(): void
    {
        $safe = Anime::factory()->create(['is_adult' => false]);
        $adult = Anime::factory()->create(['is_adult' => true]);
        $hentai = Anime::factory()->create(['is_adult' => false]);
        $hentai->genres()->attach(Genre::create(['source' => 'jikan', 'external_id' => 12, 'name' => 'Hentai', 'slug' => 'hentai']));
        $both = Character::factory()->create(['source' => 'jikan', 'name' => 'Ambos']);
        $both->animes()->attach([$safe->id, $adult->id]);
        $onlyAdult = Character::factory()->create(['source' => 'jikan', 'name' => 'Adulto']);
        $onlyAdult->animes()->attach($adult->id);
        $onlyHentai = Character::factory()->create(['source' => 'jikan', 'name' => 'Hentai']);
        $onlyHentai->animes()->attach($hentai->id);
        $loose = Character::factory()->create(['source' => 'jikan', 'name' => 'Sem anime']);

        $this->actingAs($this->viewer(), 'sanctum');
        // Sem atualizar a marca, os itens da página ainda são conferidos um a um.
        $names = fn () => collect($this->getJson('/api/v1/character?sort=name')->assertOk()->json('data'))->pluck('name')->all();
        $this->assertSame(['Ambos', 'Sem anime'], $names());

        Character::refreshAdultOnly();
        $this->assertSame(['Ambos', 'Sem anime'], $names());
        $this->getJson('/api/v1/character')->assertJsonPath('meta.total', 2)->assertJsonMissingPath('data.0.adult_only');
        $this->getJson('/api/v1/character/filters')->assertOk();

        // Um anime que deixa de ser adulto devolve o personagem à lista.
        $adult->update(['is_adult' => false]);
        Character::refreshAdultOnly([$onlyAdult->id]);
        $this->assertSame(['Adulto', 'Ambos', 'Sem anime'], $names());
        $this->assertFalse($loose->fresh()->adult_only);
        $this->assertTrue($onlyHentai->fresh()->adult_only);
    }

    public function test_franquia_com_anime_adulto_sai_da_lista_e_volta_quando_ele_deixa_de_ser(): void
    {
        $safe = Anime::factory()->create(['title' => 'Segura']);
        $adult = Anime::factory()->create(['title' => 'Adulta', 'is_adult' => true]);
        $later = Anime::factory()->create(['title' => 'Depois']);
        $this->actingAs($this->viewer(), 'sanctum');
        $titles = fn () => collect($this->getJson('/api/v1/anime/franchises')->assertOk()->json('data'))->pluck('title')->all();
        $this->assertSame(['Depois', 'Segura'], $titles());

        $adult->update(['is_adult' => false]);
        $this->assertSame(['Adulta', 'Depois', 'Segura'], $titles());

        // Gênero ligado sem passar pela importação: a marca fica atrasada, a página confere ao vivo.
        $later->genres()->attach(Genre::create(['source' => 'jikan', 'external_id' => 12, 'name' => 'Hentai', 'slug' => 'hentai']));
        $this->assertSame(['Adulta', 'Segura'], $titles());
        $this->assertTrue($safe->franchise->fresh()->listed);
        $this->getJson('/api/v1/anime/franchises')->assertJsonMissingPath('data.0.listed');
    }

    public function test_opcoes_de_filtro_ficam_guardadas_ate_o_catalogo_mudar(): void
    {
        Anime::factory()->create(['type' => 'TV']);
        $this->actingAs($this->viewer(), 'sanctum');
        $types = fn () => collect($this->getJson('/api/v1/anime/franchises/filters')->assertOk()->json('data.types'))->pluck('value')->all();
        $this->assertSame(['TV'], $types());

        Anime::factory()->create(['type' => 'MOVIE']);
        $this->assertSame(['TV'], $types());
        FilterOptions::forget();
        $this->assertSame(['MOVIE', 'TV'], $types());
    }

    public function test_formato_da_tier_list_traz_so_o_que_ela_desenha_e_100_por_pagina(): void
    {
        $owner = $this->viewer();
        $lists = FranchiseList::factory()->count(30)->create(['user_id' => $owner->id]);
        foreach ($lists as $list) {
            Anime::factory()->create(['franchise_id' => $list->franchise_id]);
        }

        $this->actingAs($owner, 'sanctum');
        $full = $this->getJson('/api/v1/anime/lists?sort=tier')->assertOk()->assertJsonPath('meta.per_page', 25);
        $this->assertArrayHasKey('seasons', $full->json('data.0'));

        $slim = $this->getJson('/api/v1/anime/lists?sort=tier&view=tier')->assertOk()
            ->assertJsonPath('meta.per_page', 100)->assertJsonCount(30, 'data')
            ->assertJsonStructure(['data' => [['id', 'score', 'tier', 'tier_mode', 'franchise' => ['id', 'title', 'image']]]]);
        foreach (['seasons', 'reviews', 'scores', 'status'] as $heavy) {
            $this->assertArrayNotHasKey($heavy, $slim->json('data.0'));
        }
        $this->assertSame(
            collect($full->json('data'))->pluck('id')->all(),
            array_slice(collect($slim->json('data'))->pluck('id')->all(), 0, 25),
        );
        $this->getJson("/api/v1/anime/users/{$owner->id}/lists/seasons?view=tier")->assertOk()->assertJsonPath('meta.per_page', 100);
        $this->getJson('/api/v1/anime/lists?view=full')->assertUnprocessable()->assertJsonValidationErrors('view');
    }

    private function viewer(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }
}
