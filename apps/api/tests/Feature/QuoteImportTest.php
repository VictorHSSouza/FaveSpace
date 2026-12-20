<?php

namespace Tests\Feature;

use App\Models\Character;
use App\Models\CharacterQuote;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class QuoteImportTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const URL = '/api/v1/moderation/character-quotes/import';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function user(string $role = 'user'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_only_moderators_can_import(): void
    {
        $this->actingAs($this->user(), 'sanctum')
            ->postJson(self::URL, ['dry_run' => true, 'items' => [['character_mal_id' => 1, 'text' => 'Olá!']]])
            ->assertForbidden();
    }

    public function test_preview_classifies_and_confirmation_writes_only_new_quotes(): void
    {
        $subaru = Character::factory()->create(['mal_id' => 9001]);
        $emilia = Character::factory()->create(['mal_id' => 9002]);
        Character::factory()->create(['mal_id' => 9003, 'source' => 'outro-catalogo']);
        CharacterQuote::create(['character_id' => $subaru->id, 'text' => 'Eu conheço bem o inferno!', 'status' => 'rejected']);
        $seeded = new CharacterQuote(['character_id' => $emilia->id, 'text' => 'Outra frase.']);
        $seeded->seed_key = 'emilia-1';
        $seeded->save();

        $items = [
            ['character_mal_id' => 9001, 'text' => "  Eu sofro, se for para você não sofrer.\r\n", 'seed_key' => 'subaru-2'],
            ['character_mal_id' => 9001, 'text' => 'EU CONHEÇO BEM O INFERNO!'],
            ['character_mal_id' => 9002, 'text' => 'Frase nova, chave velha.', 'seed_key' => 'emilia-1'],
            ['character_mal_id' => 9003, 'text' => 'Personagem escondido.'],
            ['character_mal_id' => 404, 'text' => 'Ninguém.'],
            ['character_anilist_id' => 1, 'character_mal_id' => 9002, 'text' => 'Dois ids.'],
            ['character_mal_id' => 9002, 'text' => 'Spoiler em inglês.', 'language' => 'en', 'is_spoiler' => true],
            ['character_mal_id' => 9002, 'text' => 'spoiler em inglês.'],
        ];
        $admin = $this->user('admin');

        $preview = $this->actingAs($admin, 'sanctum')->postJson(self::URL, ['dry_run' => true, 'items' => $items])
            ->assertOk()->json('data');
        $this->assertSame(['new' => 2, 'duplicate' => 2, 'not_found' => 2, 'invalid' => 2], $preview['summary']);
        $this->assertSame(['new', 'duplicate', 'duplicate', 'not_found', 'not_found', 'invalid', 'new', 'invalid'], array_column($preview['items'], 'status'));
        $this->assertSame(['id' => $subaru->id, 'name' => $subaru->name], $preview['items'][0]['character']);
        $this->assertSame('Eu sofro, se for para você não sofrer.', $preview['items'][0]['text']);
        $this->assertStringContainsString('item 7', $preview['items'][7]['error']);
        $this->assertArrayNotHasKey('seed_key_value', $preview['items'][0]);
        $this->assertSame(2, CharacterQuote::count(), 'A prévia não grava');

        $this->postJson(self::URL, ['dry_run' => false, 'items' => $items])->assertOk()->assertJsonPath('data.summary.new', 2);
        $this->assertDatabaseHas('character_quotes', [
            'character_id' => $subaru->id, 'text' => 'Eu sofro, se for para você não sofrer.', 'seed_key' => 'subaru-2', 'status' => 'approved', 'language' => 'pt-BR',
        ]);
        $this->assertDatabaseHas('character_quotes', ['character_id' => $emilia->id, 'language' => 'en', 'is_spoiler' => true, 'status' => 'approved']);

        $this->postJson(self::URL, ['dry_run' => false, 'items' => $items])->assertOk()->assertJsonPath('data.summary.new', 0);
        $this->assertSame(4, CharacterQuote::count(), 'Importar de novo não repete');
    }

    public function test_batches_are_limited(): void
    {
        $this->actingAs($this->user('admin'), 'sanctum')
            ->postJson(self::URL, ['dry_run' => true, 'items' => array_fill(0, 201, ['character_mal_id' => 1, 'text' => 'Olá!'])])
            ->assertUnprocessable()->assertJsonValidationErrors('items');
    }
}
