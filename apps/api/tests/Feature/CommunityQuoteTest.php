<?php

namespace Tests\Feature;

use App\Models\Character;
use App\Models\CharacterQuote;
use App\Models\QuoteLike;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class CommunityQuoteTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_suggestions_wait_for_approval_before_anyone_sees_them(): void
    {
        $character = Character::factory()->create();
        $author = $this->user();
        $admin = $this->user('admin');

        $id = $this->actingAs($author, 'sanctum')->postJson('/api/v1/character/quotes', [
            'character_id' => $character->id, 'text' => 'Eu sou o hospital!', 'is_spoiler' => false,
        ])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');

        $this->getJson('/api/v1/character/quotes')->assertJsonPath('total', 0);
        $this->getJson("/api/v1/character/{$character->id}/quotes")->assertJsonPath('total', 0);
        $this->getJson('/api/v1/me/quote-suggestions')->assertJsonPath('data.0.status', 'pending');

        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/moderation/character-quotes?status=pending')
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.submitter.id', $author->id);
        $this->patchJson("/api/v1/moderation/character-quotes/{$id}", ['status' => 'approved'])->assertOk();
        $this->assertNotNull(CharacterQuote::find($id)->reviewed_at);

        $this->actingAs($author, 'sanctum')->getJson('/api/v1/character/quotes')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.submitter.name', $author->name)
            ->assertJsonPath('data.0.likes_count', 0);
    }

    public function test_suggestions_are_validated_and_rate_limited(): void
    {
        $character = Character::factory()->create();
        $this->actingAs($this->user(), 'sanctum');

        $this->postJson('/api/v1/character/quotes', ['character_id' => $character->id, 'text' => 'x'])->assertUnprocessable();
        $this->postJson('/api/v1/character/quotes', ['character_id' => 999999, 'text' => 'Uma frase'])->assertNotFound();
        foreach (range(1, 5) as $n) {
            $this->postJson('/api/v1/character/quotes', ['character_id' => $character->id, 'text' => "Frase número {$n}"])->assertCreated();
        }
        $this->postJson('/api/v1/character/quotes', ['character_id' => $character->id, 'text' => 'Mais uma'])->assertTooManyRequests();
    }

    public function test_likes_count_once_per_person_and_only_on_approved_quotes(): void
    {
        $approved = $this->quote();
        $pending = $this->quote(['status' => 'pending']);
        [$ana, $bia] = [$this->user(), $this->user()];

        $this->actingAs($ana, 'sanctum')->postJson("/api/v1/character/quotes/{$approved->id}/like")->assertOk()->assertJsonPath('data.likes_count', 1);
        $this->postJson("/api/v1/character/quotes/{$approved->id}/like")->assertOk()->assertJsonPath('data.likes_count', 1);
        $this->postJson("/api/v1/character/quotes/{$pending->id}/like")->assertNotFound();
        $this->getJson('/api/v1/character/quotes')->assertJsonPath('data.0.viewer_liked', true);

        $this->actingAs($bia, 'sanctum')->postJson("/api/v1/character/quotes/{$approved->id}/like")->assertJsonPath('data.likes_count', 2);
        $this->getJson('/api/v1/character/quotes')->assertJsonPath('data.0.likes_count', 2);
        $this->deleteJson("/api/v1/character/quotes/{$approved->id}/like")->assertOk()->assertJsonPath('data.likes_count', 1);
    }

    public function test_ranking_orders_by_likes_in_the_period(): void
    {
        [$old, $recent, $none] = [$this->quote(['text' => 'Antiga']), $this->quote(['text' => 'Recente']), $this->quote(['text' => 'Sem curtidas'])];
        $users = collect(range(1, 3))->map(fn () => $this->user());
        foreach ($users as $user) {
            $like = QuoteLike::create(['character_quote_id' => $old->id, 'user_id' => $user->id]);
            $like->forceFill(['created_at' => now()->subDays(20)])->save();
        }
        QuoteLike::create(['character_quote_id' => $recent->id, 'user_id' => $users[0]->id]);

        $this->actingAs($users[1], 'sanctum');
        $this->assertSame([$old->id, $recent->id], array_column($this->getJson('/api/v1/character/quotes/ranking')->assertOk()->json('data'), 'id'));
        $this->assertSame([$recent->id], array_column($this->getJson('/api/v1/character/quotes/ranking?period=week')->json('data'), 'id'));
        $this->assertNotContains($none->id, array_column($this->getJson('/api/v1/character/quotes/ranking')->json('data'), 'id'));
    }

    private function user(string $role = 'user'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function quote(array $attributes = []): CharacterQuote
    {
        return CharacterQuote::create([
            'character_id' => Character::factory()->create()->id, 'text' => 'Uma citação', 'language' => 'pt-BR', 'is_spoiler' => false,
            ...$attributes,
        ]);
    }
}
