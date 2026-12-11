<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\Character;
use App\Models\Description;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DescriptionImportTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/moderation/descriptions/import';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function item(array $overrides = []): array
    {
        return array_merge(['type' => 'anime', 'language' => 'pt-BR', 'text' => 'Uma sinopse revisada.'], $overrides);
    }

    public function test_only_moderators_can_import(): void
    {
        $member = User::factory()->create();
        $member->assignRole('user');

        $this->actingAs($member, 'sanctum')
            ->postJson(self::URL, ['dry_run' => true, 'items' => [$this->item(['anilist_id' => 1])]])
            ->assertForbidden();
    }

    public function test_preview_classifies_items_without_writing(): void
    {
        $fresh = Anime::factory()->create(['source' => 'anilist', 'external_id' => 101, 'mal_id' => 9001]);
        $translated = Anime::factory()->create(['source' => 'anilist', 'external_id' => 102]);
        $same = Anime::factory()->create(['source' => 'anilist', 'external_id' => 103]);
        $character = Character::factory()->create(['source' => 'anilist', 'external_id' => 201, 'mal_id' => 7001]);
        Description::factory()->for($translated, 'describable')->create([
            'language' => 'pt-BR', 'origin' => 'machine', 'provider' => null, 'text' => 'Tradução automática.',
        ]);
        Description::factory()->for($same, 'describable')->create([
            'language' => 'pt-BR', 'origin' => 'favespace', 'provider' => null, 'text' => 'Igual.',
        ]);

        $response = $this->actingAs($this->admin(), 'sanctum')->postJson(self::URL, ['dry_run' => true, 'items' => [
            $this->item(['mal_id' => 9001, 'text' => "Texto novo.\n(Source: Crunchyroll)"]),
            $this->item(['anilist_id' => 102, 'text' => 'Texto revisado.', 'has_spoilers' => true]),
            $this->item(['anilist_id' => 103, 'text' => 'Igual.']),
            $this->item(['type' => 'character', 'mal_id' => 7001]),
            $this->item(['anilist_id' => 999]),
            $this->item(['anilist_id' => 101, 'mal_id' => 9001]),
            $this->item(['anilist_id' => 102, 'language' => 'en']),
            $this->item(['mal_id' => 9001]),
        ]])->assertOk();

        $response->assertJsonPath('data.dry_run', true)
            ->assertJsonPath('data.summary', ['new' => 2, 'replace' => 1, 'unchanged' => 1, 'not_found' => 1, 'invalid' => 3])
            ->assertJsonPath('data.items.0.status', 'new')
            ->assertJsonPath('data.items.0.target.id', $fresh->id)
            ->assertJsonPath('data.items.0.text', 'Texto novo.')
            ->assertJsonPath('data.items.0.source_credit', 'Crunchyroll')
            ->assertJsonPath('data.items.1.status', 'replace')
            ->assertJsonPath('data.items.1.current.text', 'Tradução automática.')
            ->assertJsonPath('data.items.1.current.origin', 'machine')
            ->assertJsonPath('data.items.2.status', 'unchanged')
            ->assertJsonPath('data.items.3.status', 'new')
            ->assertJsonPath('data.items.3.target.id', $character->id)
            ->assertJsonPath('data.items.4.status', 'not_found')
            ->assertJsonPath('data.items.5.status', 'invalid')
            ->assertJsonPath('data.items.6.status', 'invalid')
            ->assertJsonPath('data.items.7.status', 'invalid');
        $this->assertStringContainsString('item 1', $response->json('data.items.7.error'));
        $this->assertSame('Use só um id: anilist_id ou mal_id, não os dois.', $response->json('data.items.5.error'));
        $this->assertSame('Por enquanto, só o idioma pt-BR é aceito.', $response->json('data.items.6.error'));

        $this->assertSame(0, Description::where('origin', 'favespace')->where('text', '!=', 'Igual.')->count());
        $this->assertSame('approved', Description::where('text', 'Tradução automática.')->value('status'));
    }

    public function test_confirm_writes_reviewed_texts_and_keeps_the_previous_one_replaced(): void
    {
        config(['services.anime.provider' => 'anilist']);
        $admin = $this->admin();
        $anime = Anime::factory()->create(['source' => 'anilist', 'external_id' => 102]);
        Description::factory()->for($anime, 'describable')->create(['text' => 'English synopsis.']);
        $machine = Description::factory()->for($anime, 'describable')->create([
            'language' => 'pt-BR', 'origin' => 'machine', 'provider' => null, 'text' => 'Tradução automática.',
        ]);
        $batch = ['dry_run' => false, 'items' => [
            $this->item(['anilist_id' => 102, 'text' => 'Texto revisado.', 'source_credit' => 'Crunchyroll']),
            $this->item(['anilist_id' => 999]),
        ]];

        $this->actingAs($admin, 'sanctum')->postJson(self::URL, $batch)
            ->assertOk()
            ->assertJsonPath('data.summary.replace', 1)
            ->assertJsonPath('data.summary.not_found', 1);

        $this->assertSame('replaced', $machine->fresh()->status);
        $this->assertDatabaseHas('descriptions', [
            'describable_type' => 'anime', 'describable_id' => $anime->id, 'language' => 'pt-BR',
            'text' => 'Texto revisado.', 'origin' => 'favespace', 'status' => 'approved',
            'source_credit' => 'Crunchyroll', 'submitted_by' => $admin->id, 'reviewed_by' => $admin->id,
        ]);
        $this->assertSame('approved', Description::where('origin', 'provider')->value('status'));

        // Reenviar o mesmo lote não duplica nada.
        $this->actingAs($admin, 'sanctum')->postJson(self::URL, $batch)
            ->assertJsonPath('data.summary.unchanged', 1)
            ->assertJsonPath('data.summary.replace', 0);
        $this->assertSame(1, Description::where('language', 'pt-BR')->where('status', 'approved')->count());

        // E a sinopse em pt-BR passa a ser a exibida.
        $this->actingAs($admin, 'sanctum')->getJson("/api/v1/anime/{$anime->id}", ['Accept-Language' => 'pt-BR'])
            ->assertJsonPath('data.description.text', 'Texto revisado.')
            ->assertJsonPath('data.description.origin', 'favespace')
            ->assertJsonPath('data.description_languages', ['en', 'pt-BR']);
    }

    public function test_the_batch_itself_is_validated(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'sanctum')->postJson(self::URL, ['items' => [$this->item(['anilist_id' => 1])]])
            ->assertUnprocessable()->assertJsonValidationErrors('dry_run');
        $this->actingAs($admin, 'sanctum')->postJson(self::URL, ['dry_run' => true, 'items' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->actingAs($admin, 'sanctum')->postJson(self::URL, [
            'dry_run' => true, 'items' => array_fill(0, 201, $this->item(['anilist_id' => 1])),
        ])->assertUnprocessable()->assertJsonValidationErrors('items');
    }
}
