<?php

namespace Tests\Feature;

use App\Models\FranchiseList;
use App\Models\User;
use App\Notifications\ReviewActivity;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_notifications_carry_actor_target_and_comment_excerpt(): void
    {
        [$list, $review, $owner, $actor] = $this->fixture();
        $comment = $review->comments()->create(['user_id' => $actor->id, 'body' => 'Que resenha boa!']);
        $owner->notifyNow(new ReviewActivity('franchise', $review->id, $actor->id, 'comment', $comment->id));

        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.kind', 'review_comment')
            ->assertJsonPath('data.0.actor.id', $actor->id)
            ->assertJsonPath('data.0.actor.username', $actor->username)
            ->assertJsonPath('data.0.target', ['type' => 'entry', 'id' => $list->id, 'owner_id' => $owner->id, 'franchise_id' => $list->franchise_id])
            ->assertJsonPath('data.0.excerpt', 'Que resenha boa!')
            ->assertJsonPath('data.0.read_at', null);
    }

    public function test_follow_requests_link_to_the_request_and_the_requester(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $owner = User::factory()->create(['visibility' => 'private']);
        $requester = User::factory()->create();
        $id = $this->actingAs($requester, 'sanctum')->postJson("/api/v1/users/{$owner->id}/follow")
            ->assertStatus(202)->json('data.follow_request_id');

        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('data.0.kind', 'follow_requested')
            ->assertJsonPath('data.0.follow_request_id', $id)
            ->assertJsonPath('data.0.target', ['type' => 'profile', 'id' => $requester->id, 'owner_id' => null]);
    }

    public function test_unread_count_and_read_all_only_touch_visible_notifications(): void
    {
        [$list, $review, $owner, $actor] = $this->fixture();
        foreach (range(1, 3) as $ignored) {
            $owner->notifyNow(new ReviewActivity('franchise', $review->id, $actor->id, 'like'));
        }
        $hidden = $list->reviews()->create(['review' => 'Hidden', 'is_public' => true]);
        $owner->notifyNow(new ReviewActivity('franchise', $hidden->id, $actor->id, 'like'));
        $hidden->forceFill(['hidden_at' => now()])->save();
        $this->actingAs($owner, 'sanctum');

        $this->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('data.unread', 3);
        $this->patchJson('/api/v1/notifications/'.$this->getJson('/api/v1/notifications')->json('data.0.id'))->assertOk();
        $this->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.unread', 2);

        $this->postJson('/api/v1/notifications/read-all')->assertOk()->assertJsonPath('data.updated', 2);
        $this->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.unread', 0);
        $this->assertSame(1, $owner->notifications()->reorder()->whereNull('read_at')->count());
    }

    public function test_marking_as_read_does_not_need_a_verified_email(): void
    {
        [, $review, $owner, $actor] = $this->fixture();
        foreach (range(1, 2) as $ignored) {
            $owner->notifyNow(new ReviewActivity('franchise', $review->id, $actor->id, 'like'));
        }
        $owner->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($owner, 'sanctum');

        $this->patchJson('/api/v1/notifications/'.$this->getJson('/api/v1/notifications')->json('data.0.id'))->assertOk();
        $this->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.unread', 1);
        $this->postJson('/api/v1/notifications/read-all')->assertOk()->assertJsonPath('data.updated', 1);

        // O resto continua esperando a confirmação.
        $this->postJson("/api/v1/users/{$actor->id}/follow")->assertForbidden();
    }

    public function test_other_users_cannot_read_someone_elses_notifications(): void
    {
        [, $review, $owner, $actor] = $this->fixture();
        $owner->notifyNow(new ReviewActivity('franchise', $review->id, $actor->id, 'like'));

        $this->actingAs($actor, 'sanctum')->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.unread', 0);
        $this->postJson('/api/v1/notifications/read-all')->assertJsonPath('data.updated', 0);
        $this->assertNull($owner->notifications()->first()->read_at);
    }

    private function fixture(): array
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $owner = User::factory()->create();
        $actor = User::factory()->create();
        $owner->assignRole('user');
        $actor->assignRole('user');
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id]);

        return [$list, $list->reviews()->create(['review' => 'Public', 'is_public' => true]), $owner, $actor];
    }
}
