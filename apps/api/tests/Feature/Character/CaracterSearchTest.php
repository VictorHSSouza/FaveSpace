<?php

namespace Tests\Feature\Character;

use App\Models\Anime;
use App\Models\Character;
use App\Models\CharacterNickname;
use App\Models\Franchise;
use App\Models\FranchiseList;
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
        $response->assertJsonPath('data.0.name', 'Luffy');
    }

    public function test_busca_com_texto_ordena_por_relevancia_e_pesa_a_biblioteca(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $make = fn (string $name, int $favourites) => Character::factory()->create(['name' => $name, 'favourites' => $favourites, 'source' => 'jikan']);
        $make('Anton Ferner', 3);
        $make('Bob Fernandez', 0);
        $make('Fernando', 50);
        $make('Fern', 8000);
        $obscure = $make('Fernobelia', 10);
        $franchise = Franchise::factory()->create();
        Anime::factory()->create(['franchise_id' => $franchise->id])->characters()->attach($obscure->id);
        FranchiseList::factory()->create(['user_id' => $user->id, 'franchise_id' => $franchise->id]);

        // Começa com o texto antes de ter uma palavra com ele; em cada faixa, favoritos com peso
        // dez para a biblioteca (11 × 10 passa de 51, mas não de 8001).
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/character/search?q=fern')
            ->assertOk()
            ->assertJsonPath('data.*.name', ['Fern', 'Fernobelia', 'Fernando', 'Anton Ferner', 'Bob Fernandez']);

        // Uma ordem pedida continua valendo.
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/character/search?q=fern&sort=name')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Anton Ferner');
    }

    public function test_apelido_que_comeca_com_o_texto_conta_como_nome_na_ordem(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $izuku = Character::factory()->create(['name' => 'Izuku Midoriya', 'favourites' => 9000, 'source' => 'jikan']);
        CharacterNickname::create(['character_id' => $izuku->id, 'nickname' => 'Deku (デク)']);
        Character::factory()->create(['name' => 'Deku', 'favourites' => 5, 'source' => 'jikan']);
        $satoshi = Character::factory()->create(['name' => 'Satoshi', 'favourites' => 4000, 'source' => 'jikan']);
        CharacterNickname::create(['character_id' => $satoshi->id, 'nickname' => 'Ash Ketchum']);
        Character::factory()->create(['name' => 'Ashcroft', 'favourites' => 3, 'source' => 'jikan']);
        Character::factory()->create(['name' => 'Dax Ash', 'favourites' => 8000, 'source' => 'jikan']);
        $tanjirou = Character::factory()->create(['name' => 'Tanjirou Kamado', 'favourites' => 99000, 'source' => 'jikan']);
        CharacterNickname::create(['character_id' => $tanjirou->id, 'nickname' => 'Gonpachirou']);
        Character::factory()->create(['name' => 'Gon Freecss', 'favourites' => 15000, 'source' => 'jikan']);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/character/search?q=deku')
            ->assertOk()->assertJsonPath('data.*.name', ['Izuku Midoriya', 'Deku']);
        $this->getJson('/api/v1/character/search?q=ash')
            ->assertOk()->assertJsonPath('data.*.name', ['Satoshi', 'Ashcroft', 'Dax Ash']);
        $this->getJson('/api/v1/character/search?q=gon')
            ->assertOk()->assertJsonPath('data.*.name', ['Gon Freecss', 'Tanjirou Kamado']);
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

        $response->assertStatus(200);
        $response->assertJsonCount(0, 'data');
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
        $byNick->assertJsonPath('data.0.name', 'Monkey D. Luffy');

        $filtered = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/character/search?gender=Male&favourites_min=1000&anime_id='.$anime->id.'&role=MAIN&sort=favourites&order=desc');
        $filtered->assertStatus(200);
        $filtered->assertJsonCount(1, 'data');
        $filtered->assertJsonPath('data.0.name', 'Monkey D. Luffy');
    }
}
