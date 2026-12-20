<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\Challenge;
use App\Models\Character;
use App\Models\Franchise;
use App\Models\User;
use Database\Seeders\ChallengeSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ChallengeTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_couples_rank_by_points_and_ignore_the_order_inside_the_pair(): void
    {
        $challenge = $this->challenge(['group_size' => 2]);
        [$a, $b, $c, $d] = Character::factory()->count(4)->create()->all();
        [$ana, $bia, $caio] = [$this->user(), $this->user(), $this->user()];

        $this->vote($ana, $challenge, [[$a->id, $b->id], [$c->id, $d->id]])->assertCreated();
        $this->vote($bia, $challenge, [[$b->id, $a->id]])->assertCreated();
        $this->vote($caio, $challenge, [[$c->id, $d->id], [$a->id, $b->id]])->assertCreated();

        // A & B: 5 + 5 + 4 = 14 (dois 1º lugares); C & D: 4 + 5 = 9.
        $ranking = $this->actingAs($ana, 'sanctum')->getJson("/api/v1/challenges/{$challenge->slug}/ranking")->assertOk();
        $ranking->assertJsonPath('data.participants', 3)
            ->assertJsonPath('data.rows.0.group_key', "{$a->id}-{$b->id}")
            ->assertJsonPath('data.rows.0.points', 14)
            ->assertJsonPath('data.rows.0.votes', 3)
            ->assertJsonPath('data.rows.0.first_places', 2)
            ->assertJsonPath('data.rows.0.share', 100)
            ->assertJsonPath('data.rows.0.viewer_position', 1)
            ->assertJsonPath('data.rows.0.characters.0.id', $a->id)
            ->assertJsonPath('data.rows.1.points', 9)
            ->assertJsonPath('data.rows.1.share', 67);
        $this->getJson("/api/v1/challenges/{$challenge->slug}")->assertOk()
            ->assertJsonPath('data.entries_count', 3)
            ->assertJsonPath('data.viewer_participated', true)
            ->assertJsonPath('data.viewer_entry.picks.0.characters.1.id', $b->id);
    }

    public function test_entries_must_fit_the_challenge(): void
    {
        $franchise = Franchise::factory()->create();
        $anime = Anime::factory()->create(['franchise_id' => $franchise->id]);
        [$inside, $outside, $other] = Character::factory()->count(3)->create()->all();
        $anime->characters()->attach([$inside->id, $other->id]);
        $trio = $this->challenge(['group_size' => 3, 'max_picks' => 2]);
        $scoped = $this->challenge(['scope' => ['franchise_ids' => [$franchise->id]]]);
        $user = $this->user();

        $this->vote($user, $trio, [[$inside->id, $outside->id]])->assertUnprocessable()->assertJsonValidationErrors('picks.0.character_ids');
        $this->vote($user, $trio, [[$inside->id, $outside->id, $inside->id]])->assertUnprocessable();
        $this->vote($user, $trio, [[$inside->id, $outside->id, $other->id], [$other->id, $inside->id, $outside->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('picks.1');
        $this->vote($user, $trio, array_fill(0, 3, [$inside->id, $outside->id, $other->id]))->assertUnprocessable()->assertJsonValidationErrors('picks');
        $this->vote($user, $trio, [[$inside->id, $outside->id, 999999]])->assertUnprocessable()->assertJsonValidationErrors('picks');
        $this->vote($user, $scoped, [[$outside->id]])->assertUnprocessable()->assertJsonValidationErrors('picks');
        $this->vote($user, $scoped, [[$inside->id], [$other->id]])->assertCreated();

        $closed = $this->challenge(['status' => 'closed']);
        $this->vote($user, $closed, [[$inside->id]])->assertNotFound();
        $ended = $this->challenge(['ends_at' => now()->subMinute()]);
        $this->vote($user, $ended, [[$inside->id]])->assertUnprocessable()->assertJsonValidationErrors('challenge');
    }

    public function test_saving_again_replaces_the_top_and_deleting_removes_it(): void
    {
        $challenge = $this->challenge();
        [$a, $b, $c] = Character::factory()->count(3)->create()->all();
        $user = $this->user();

        $this->vote($user, $challenge, [[$a->id], [$b->id]], ['caption' => 'Meu top'])->assertCreated();
        $this->vote($user, $challenge, [[$c->id]])->assertOk()
            ->assertJsonCount(1, 'data.picks')->assertJsonPath('data.picks.0.characters.0.id', $c->id)
            ->assertJsonPath('data.caption', 'Meu top');
        $this->assertDatabaseCount('challenge_picks', 1);

        $this->deleteJson("/api/v1/challenges/{$challenge->slug}/entry")->assertOk();
        $this->assertDatabaseCount('challenge_entries', 0);
        $this->assertDatabaseCount('challenge_picks', 0);
    }

    public function test_ranking_opens_after_voting_and_following_scope_respects_visibility(): void
    {
        $challenge = $this->challenge();
        [$a, $b] = Character::factory()->count(2)->create()->all();
        [$me, $friend, $secret, $stranger] = [$this->user(), $this->user(), $this->user(), $this->user()];
        $me->following()->attach([$friend->id, $secret->id]);

        $this->vote($friend, $challenge, [[$a->id]])->assertCreated();
        $this->vote($secret, $challenge, [[$b->id]], ['visibility' => 'private'])->assertCreated();
        $this->vote($stranger, $challenge, [[$b->id]])->assertCreated();

        $this->actingAs($me, 'sanctum')->getJson("/api/v1/challenges/{$challenge->slug}/ranking")->assertForbidden();
        $this->vote($me, $challenge, [[$a->id]])->assertCreated();
        $this->getJson("/api/v1/challenges/{$challenge->slug}/ranking")->assertOk()->assertJsonPath('data.participants', 4);
        $this->getJson("/api/v1/challenges/{$challenge->slug}/ranking?scope=following")->assertOk()
            ->assertJsonPath('data.participants', 1)
            ->assertJsonCount(1, 'data.rows')
            ->assertJsonPath('data.rows.0.group_key', (string) $a->id);

        $challenge->update(['status' => 'closed']);
        $this->actingAs($this->user(), 'sanctum')->getJson("/api/v1/challenges/{$challenge->slug}/ranking")->assertOk();
    }

    public function test_listing_shows_published_challenges_featured_first(): void
    {
        $plain = $this->challenge(['title' => 'Comum']);
        $featured = $this->challenge(['title' => 'Destaque', 'featured' => true]);
        $closed = $this->challenge(['title' => 'Encerrado', 'status' => 'closed']);
        $this->challenge(['title' => 'Sugerido', 'status' => 'suggested']);
        $user = $this->user();

        $ids = array_column($this->actingAs($user, 'sanctum')->getJson('/api/v1/challenges')->assertOk()->json('data'), 'id');
        $this->assertSame([$featured->id, $plain->id, $closed->id], $ids);
        $this->getJson('/api/v1/challenges?status=closed')->assertJsonCount(1, 'data');

        $this->vote($user, $plain, [[Character::factory()->create()->id]])->assertCreated();
        $this->getJson('/api/v1/challenges?participated=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $plain->id);
    }

    public function test_listing_shows_leaders_only_where_the_ranking_is_open_and_counts_followed_votes(): void
    {
        $challenge = $this->challenge();
        [$a, $b, $c, $d] = Character::factory()->count(4)->create()->all();
        [$me, $friend, $secret, $stranger] = [$this->user(), $this->user(), $this->user(), $this->user()];
        $me->following()->attach([$friend->id, $secret->id]);

        $this->vote($friend, $challenge, [[$a->id], [$b->id]])->assertCreated();
        $this->vote($secret, $challenge, [[$a->id], [$c->id]], ['visibility' => 'private'])->assertCreated();
        $this->vote($stranger, $challenge, [[$b->id], [$d->id]])->assertCreated();

        // Sem o meu voto, o ranking do aberto fica fechado; o voto privado não entra na contagem.
        $this->actingAs($me, 'sanctum')->getJson('/api/v1/challenges')->assertOk()
            ->assertJsonPath('data.0.leaders', null)
            ->assertJsonPath('data.0.following_votes', 1);

        $this->vote($me, $challenge, [[$c->id], [$a->id]])->assertCreated();
        $this->getJson('/api/v1/challenges')->assertOk()
            ->assertJsonCount(3, 'data.0.leaders')
            ->assertJsonPath('data.0.leaders.0.group_key', (string) $a->id)
            ->assertJsonPath('data.0.leaders.0.characters.0.id', $a->id)
            ->assertJsonPath('data.0.leaders.0.share', 75)
            ->assertJsonPath('data.0.leaders.0.viewer_position', 2)
            ->assertJsonPath('data.0.leaders.1.viewer_position', null);

        $challenge->update(['status' => 'closed']);
        $this->actingAs($this->user(), 'sanctum')->getJson('/api/v1/challenges')->assertOk()
            ->assertJsonPath('data.0.leaders.0.group_key', (string) $a->id)
            ->assertJsonPath('data.0.following_votes', 0);
    }

    public function test_users_suggest_and_admins_review_challenges(): void
    {
        $user = $this->user();
        $admin = $this->user('admin');

        $slug = $this->actingAs($user, 'sanctum')->postJson('/api/v1/challenge-suggestions', ['title' => 'Melhor mentor', 'group_size' => 1])
            ->assertCreated()->assertJsonPath('data.status', 'suggested')->assertJsonPath('data.suggested_by.id', $user->id)->json('data.slug');
        $this->getJson("/api/v1/challenges/{$slug}")->assertOk();
        $this->getJson('/api/v1/challenges')->assertJsonCount(0, 'data');
        $this->actingAs($this->user(), 'sanctum')->getJson("/api/v1/challenges/{$slug}")->assertNotFound();
        $this->getJson('/api/v1/moderation/challenges')->assertForbidden();

        $this->actingAs($user, 'sanctum');
        $this->postJson('/api/v1/challenge-suggestions', ['title' => 'Dois', 'group_size' => 2])->assertCreated();
        $this->postJson('/api/v1/challenge-suggestions', ['title' => 'Três', 'group_size' => 3])->assertCreated();
        $this->postJson('/api/v1/challenge-suggestions', ['title' => 'Quatro', 'group_size' => 1])->assertTooManyRequests();

        $id = Challenge::where('slug', $slug)->value('id');
        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/moderation/challenges?status=suggested')->assertOk()->assertJsonCount(3, 'data');
        $this->patchJson("/api/v1/moderation/challenges/{$id}", ['status' => 'active', 'featured' => true])->assertOk()
            ->assertJsonPath('data.status', 'active')->assertJsonPath('data.featured', true);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/challenges')->assertJsonCount(1, 'data');

        $this->vote($user, Challenge::find($id), [[Character::factory()->create()->id]])->assertCreated();
        $this->actingAs($admin, 'sanctum')->patchJson("/api/v1/moderation/challenges/{$id}", ['group_size' => 2])->assertUnprocessable();
        $this->postJson('/api/v1/moderation/challenges', ['title' => 'Melhor mentor', 'group_size' => 1])->assertCreated()
            ->assertJsonPath('data.slug', 'melhor-mentor-2')->assertJsonPath('data.status', 'active');
        $this->deleteJson("/api/v1/moderation/challenges/{$id}")->assertOk();
        $this->assertDatabaseCount('challenge_entries', 0);
    }

    public function test_profiles_list_visible_tops_and_the_feed_shows_them(): void
    {
        $challenge = $this->challenge(['title' => 'Melhor vilão']);
        $secret = $this->challenge(['title' => 'Segredo']);
        [$a, $b] = Character::factory()->count(2)->create()->all();
        [$me, $friend, $stranger] = [$this->user(), $this->user(), $this->user()];
        $me->following()->attach($friend->id);

        $this->vote($friend, $challenge, [[$a->id], [$b->id]], ['caption' => 'Sem discussão'])->assertCreated();
        $this->vote($friend, $secret, [[$b->id]], ['visibility' => 'private'])->assertCreated();
        $this->vote($stranger, $challenge, [[$b->id]])->assertCreated();

        $this->actingAs($me, 'sanctum')->getJson("/api/v1/users/{$friend->id}/challenge-entries")->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.challenge.title', 'Melhor vilão')
            ->assertJsonPath('data.0.picks.0.characters.0.id', $a->id)
            ->assertJsonPath('data.0.caption', 'Sem discussão');
        $this->actingAs($friend, 'sanctum')->getJson("/api/v1/users/{$friend->id}/challenge-entries")->assertJsonCount(2, 'data');

        $feed = $this->actingAs($me, 'sanctum')->getJson('/api/v1/feed')->assertOk();
        $items = collect($feed->json('data'))->where('type', 'challenge_entry')->values();
        $this->assertCount(1, $items);
        $this->assertSame($friend->id, $items[0]['user']['id']);
        $this->assertSame($challenge->slug, $items[0]['challenge']['slug']);
        $this->assertSame([1, 2], array_column($items[0]['picks'], 'position'));
    }

    public function test_seeder_creates_the_official_pack_once(): void
    {
        $this->seed(ChallengeSeeder::class);
        $this->seed(ChallengeSeeder::class);

        $this->assertSame(12, Challenge::count());
        $this->assertSame(2, Challenge::where('slug', 'melhor-casal')->value('group_size'));
        $this->assertSame(3, Challenge::where('slug', 'melhor-trio')->value('group_size'));
    }

    private function user(string $role = 'user'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function challenge(array $attributes = []): Challenge
    {
        $title = $attributes['title'] ?? 'Desafio '.fake()->unique()->numberBetween(1, 99999);

        return Challenge::create([
            'title' => $title, 'slug' => str($title)->slug()->value(), 'group_size' => 1, 'max_picks' => 5, 'status' => 'active',
            ...$attributes,
        ]);
    }

    private function vote(User $user, Challenge $challenge, array $groups, array $extra = [])
    {
        return $this->actingAs($user, 'sanctum')->putJson("/api/v1/challenges/{$challenge->slug}/entry", [
            'picks' => array_map(fn (array $ids) => ['character_ids' => $ids], $groups),
            ...$extra,
        ]);
    }
}
