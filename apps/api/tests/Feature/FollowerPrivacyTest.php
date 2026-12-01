<?php

namespace Tests\Feature;

use App\Models\AnimeList;
use App\Models\AnimeVideo;
use App\Models\CloseFriendMembership;
use App\Models\FollowRequest;
use App\Models\FranchiseList;
use App\Models\User;
use App\Notifications\CloseFriendInvited;
use App\Notifications\ReviewActivity;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FollowerPrivacyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    private function user(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole('user');

        return $user;
    }

    public static function audienceCases(): array
    {
        return [
            'public stranger' => ['public', 'public', 'none', true],
            'private pending' => ['private', 'followers', 'pending', false],
            'approved follower' => ['private', 'followers', 'follower', true],
            'public friends require reciprocity' => ['public', 'friends', 'follower', false],
            'private friends require reciprocity' => ['private', 'friends', 'follower', false],
            'public mutual friends' => ['public', 'friends', 'mutual', true],
            'private mutual friends' => ['private', 'friends', 'mutual', true],
            'close is not mutual' => ['public', 'friends', 'close', false],
            'public close' => ['public', 'close_friends', 'close', true],
            'private close' => ['private', 'close_friends', 'close', true],
            'private text excludes approved follower' => ['private', 'private', 'follower', false],
        ];
    }

    #[DataProvider('audienceCases')]
    public function test_audiences_apply_consistently_to_profile_lists_reviews_and_video(string $profile, string $audience, string $relationship, bool $allowed): void
    {
        $owner = $this->user(['visibility' => $profile]);
        $viewer = $this->user();
        $list = FranchiseList::factory()->create(['user_id' => $owner->id, 'visibility' => $audience]);
        $review = $list->reviews()->create(['review' => 'Five audiences', 'visibility' => $audience]);
        $video = AnimeVideo::factory()->create(['user_id' => $owner->id, 'visibility' => $audience]);
        if ($relationship === 'pending') {
            FollowRequest::create(['requester_id' => $viewer->id, 'target_id' => $owner->id]);
        }
        if (in_array($relationship, ['follower', 'mutual', 'close'], true)) {
            $viewer->following()->attach($owner->id);
        }
        if ($relationship === 'mutual') {
            $owner->following()->attach($viewer->id);
        }
        if ($relationship === 'close') {
            CloseFriendMembership::factory()->create(['owner_id' => $owner->id, 'member_id' => $viewer->id]);
        }
        $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/anime/lists/{$list->id}")->assertStatus($allowed ? 200 : 403);
        $this->getJson("/api/v1/reviews/franchise/{$review->id}")->assertStatus($allowed ? 200 : 404);
        $this->getJson("/api/v1/anime/videos/{$video->id}")->assertStatus($allowed ? 200 : 403);
        $this->getJson("/api/v1/anime/users/{$owner->id}/lists")->assertOk()->assertJsonPath('meta.total', $allowed ? 1 : 0);
    }

    public function test_requests_are_private_idempotent_and_acceptance_creates_one_follow_and_notification(): void
    {
        $owner = $this->user(['visibility' => 'private', 'bio' => 'Restricted bio']);
        $viewer = $this->user();
        $third = $this->user();
        $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/profile/{$owner->id}")->assertOk()->assertJsonPath('data.visibility', 'private')->assertJsonMissingPath('data.bio');
        $id = $this->postJson("/api/v1/users/{$owner->id}/follow")->assertStatus(202)->assertJsonPath('data.status', 'requested')->json('data.follow_request_id');
        $this->postJson("/api/v1/users/{$owner->id}/follow")->assertStatus(202)->assertJsonPath('data.follow_request_id', $id);
        $this->assertDatabaseCount('follows', 0);
        $this->assertDatabaseCount('follow_requests', 1);
        $this->assertDatabaseCount('notifications', 1);
        $this->getJson("/api/v1/profile/{$owner->id}")->assertJsonPath('data.viewer_follow_requested', true)->assertJsonPath('data.follow_request_id', $id);
        $this->getJson('/api/v1/me/follow-requests?direction=sent')->assertOk()->assertJsonPath('total', 1);
        $this->actingAs($third, 'sanctum')->getJson('/api/v1/me/follow-requests')->assertJsonPath('total', 0);
        $this->patchJson("/api/v1/follow-requests/{$id}", ['decision' => 'accepted'])->assertNotFound();
        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/notifications')->assertJsonPath('total', 1);
        $this->patchJson("/api/v1/follow-requests/{$id}", ['decision' => 'accepted'])->assertOk();
        $this->patchJson("/api/v1/follow-requests/{$id}", ['decision' => 'accepted'])->assertNotFound();
        $this->assertDatabaseCount('follows', 1);
        $this->assertDatabaseCount('follow_requests', 0);
        $this->getJson('/api/v1/notifications')->assertJsonPath('total', 0);
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/notifications')->assertJsonPath('total', 1);
        $this->getJson("/api/v1/profile/{$owner->id}")->assertJsonPath('data.bio', 'Restricted bio')->assertJsonPath('data.viewer_follow_requested', false);
        $this->postJson("/api/v1/users/{$owner->id}/follow")->assertOk()->assertJsonPath('data.status', 'following');
        $this->assertDatabaseCount('follows', 1);
    }

    public function test_following_a_public_profile_is_immediate_and_reported_to_both_sides(): void
    {
        $owner = $this->user(['visibility' => 'public']);
        $viewer = $this->user();
        $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/profile/{$owner->id}")->assertJsonPath('data.viewer_follows', false);
        $this->postJson("/api/v1/users/{$owner->id}/follow")->assertOk()->assertJsonPath('data.status', 'following');
        $this->assertDatabaseCount('follow_requests', 0);
        $this->getJson("/api/v1/profile/{$owner->id}")->assertJsonPath('data.viewer_follows', true)->assertJsonPath('data.follows_viewer', false)->assertJsonPath('data.viewer_follow_requested', false);
        $this->actingAs($owner, 'sanctum')->getJson("/api/v1/profile/{$viewer->id}")->assertJsonPath('data.viewer_follows', false)->assertJsonPath('data.follows_viewer', true);
    }

    public function test_decline_cancel_remove_and_block_do_not_restore_access(): void
    {
        $owner = $this->user(['visibility' => 'private']);
        $viewer = $this->user();
        $id = $this->actingAs($viewer, 'sanctum')->postJson("/api/v1/users/{$owner->id}/follow")->json('data.follow_request_id');
        $this->actingAs($owner, 'sanctum')->patchJson("/api/v1/follow-requests/{$id}", ['decision' => 'declined'])->assertOk();
        $id = $this->actingAs($viewer, 'sanctum')->postJson("/api/v1/users/{$owner->id}/follow")->assertStatus(202)->json('data.follow_request_id');
        $this->deleteJson("/api/v1/users/{$owner->id}/follow")->assertOk();
        $this->assertDatabaseCount('follow_requests', 0);
        $this->actingAs($owner, 'sanctum')->patchJson("/api/v1/follow-requests/{$id}", ['decision' => 'accepted'])->assertNotFound();
        $viewer->following()->attach($owner->id);
        CloseFriendMembership::factory()->create(['owner_id' => $owner->id, 'member_id' => $viewer->id]);
        $this->deleteJson("/api/v1/me/followers/{$viewer->id}")->assertOk();
        $this->assertDatabaseCount('follows', 0);
        $this->assertDatabaseCount('close_friend_memberships', 0);
        $this->actingAs($viewer, 'sanctum')->postJson("/api/v1/users/{$owner->id}/follow")->assertStatus(202);
        $this->actingAs($owner, 'sanctum')->postJson("/api/v1/users/{$viewer->id}/block")->assertOk();
        $this->assertDatabaseCount('follow_requests', 0);
        $this->deleteJson("/api/v1/users/{$viewer->id}/block")->assertOk();
        $this->assertDatabaseCount('follows', 0);
    }

    public function test_profile_transitions_convert_all_versions_and_history_without_changing_ids_timestamps_or_moderation(): void
    {
        $owner = $this->user();
        $viewer = $this->user();
        $viewer->following()->attach($owner->id);
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id]);
        $old = $list->reviews()->create(['review' => 'Old', 'visibility' => 'public']);
        $current = $list->reviews()->create(['review' => 'Current', 'visibility' => 'friends']);
        $old->forceFill(['hidden_at' => now()])->save();
        $season = AnimeList::factory()->create(['franchise_list_id' => $list->id]);
        $seasonReview = $season->reviews()->create(['review' => 'Season', 'visibility' => 'public']);
        $video = AnimeVideo::factory()->public()->create(['user_id' => $owner->id]);
        $originalTime = $old->updated_at->toDateTimeString();
        $comment = $current->comments()->create(['user_id' => $owner->id, 'body' => 'Keep']);
        $this->actingAs($owner, 'sanctum')->putJson('/api/v1/profile/me', ['visibility' => 'private'])->assertOk();
        $this->assertSame('followers', $list->fresh()->visibility);
        $this->assertSame('followers', $old->fresh()->visibility);
        $this->assertSame('friends', $current->fresh()->visibility);
        $this->assertSame('followers', $seasonReview->fresh()->visibility);
        $this->assertSame('followers', $video->fresh()->visibility);
        $this->assertSame('followers', $list->reviewPublication()->first()->history_visibility);
        $this->assertSame($current->id, $list->reviewPublication()->first()->currentId());
        $this->assertSame($originalTime, $old->fresh()->updated_at->toDateTimeString());
        $this->assertNotNull($old->fresh()->hidden_at);
        $pending = $this->user();
        $this->actingAs($pending, 'sanctum')->postJson("/api/v1/users/{$owner->id}/follow")->assertStatus(202);
        $this->actingAs($owner, 'sanctum')->putJson('/api/v1/profile/me', ['visibility' => 'public'])->assertOk();
        $this->assertSame('public', $old->fresh()->visibility);
        $this->assertSame('public', $video->fresh()->visibility);
        $this->assertSame('friends', $current->fresh()->visibility);
        $this->assertDatabaseHas('follows', ['follower_id' => $pending->id, 'following_id' => $owner->id]);
        $this->assertDatabaseCount('follow_requests', 0);
        $this->assertDatabaseHas('review_comments', ['id' => $comment->id]);
        $this->assertDatabaseCount('franchise_list_reviews', 2);
    }

    public function test_invalid_profile_and_content_audiences_are_rejected_including_aliases_and_history(): void
    {
        $owner = $this->user();
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id]);
        $review = $list->reviews()->create(['review' => 'Text', 'visibility' => 'public']);
        $this->actingAs($owner, 'sanctum')->putJson('/api/v1/profile/me', ['visibility' => 'friends'])->assertUnprocessable()->assertJsonValidationErrors('visibility');
        $this->patchJson("/api/v1/anime/lists/{$list->id}", ['visibility' => 'followers'])->assertUnprocessable();
        $this->putJson('/api/v1/profile/me', ['visibility' => 'private'])->assertOk();
        foreach ([['is_public' => true], ['visibility' => 'public'], ['review_is_public' => true], ['review_visibility' => 'public'], ['history_visibility' => 'public']] as $body) {
            $this->patchJson("/api/v1/anime/lists/{$list->id}", $body)->assertUnprocessable();
        }
        $this->patchJson("/api/v1/anime/lists/{$list->id}/reviews/{$review->id}", ['is_public' => true])->assertUnprocessable();
        $this->assertSame('followers', $review->fresh()->visibility);
    }

    public function test_direct_close_membership_requires_follow_and_legacy_invitations_are_gone(): void
    {
        $owner = $this->user();
        $viewer = $this->user();
        $this->actingAs($owner, 'sanctum')->postJson("/api/v1/users/{$viewer->id}/close-friends")->assertUnprocessable();
        $viewer->following()->attach($owner->id);
        $id = $this->postJson("/api/v1/users/{$viewer->id}/close-friends")->assertCreated()->json('data.id');
        $this->postJson("/api/v1/users/{$viewer->id}/close-friends")->assertOk()->assertJsonPath('data.id', $id);
        $this->assertDatabaseCount('notifications', 0);
        $this->getJson('/api/v1/me/close-friend-invitations')->assertStatus(410);
        $this->patchJson('/api/v1/close-friend-invitations/99999', ['decision' => 'accepted'])->assertStatus(410);
        $this->assertFalse((new CloseFriendInvited($id, $owner->id))->shouldSend($viewer, 'database'));
        DB::table('follows')->where('follower_id', $viewer->id)->where('following_id', $owner->id)->delete();
        $this->assertDatabaseCount('close_friend_memberships', 0);
    }

    public function test_opening_profile_rolls_back_profile_content_and_pending_approvals_on_failure(): void
    {
        $owner = $this->user(['visibility' => 'private']);
        $viewer = $this->user();
        $list = FranchiseList::factory()->create(['user_id' => $owner->id, 'visibility' => 'followers']);
        FollowRequest::create(['requester_id' => $viewer->id, 'target_id' => $owner->id]);
        DB::unprepared("CREATE TRIGGER test_deny_follow BEFORE INSERT ON follows BEGIN SELECT RAISE(ABORT, 'Simulated failure'); END");
        try {
            $this->actingAs($owner, 'sanctum')->putJson('/api/v1/profile/me', ['visibility' => 'public'])->assertServerError();
            $this->assertSame('private', $owner->fresh()->visibility);
            $this->assertSame('followers', $list->fresh()->visibility);
            $this->assertDatabaseCount('follow_requests', 1);
            $this->assertDatabaseCount('follows', 0);
        } finally {
            DB::unprepared('DROP TRIGGER test_deny_follow');
        }
    }

    public function test_followers_favorites_shares_and_notifications_recheck_access_after_unfollow(): void
    {
        $owner = $this->user(['visibility' => 'private']);
        $viewer = $this->user();
        $viewer->following()->attach($owner->id);
        $list = FranchiseList::factory()->create(['user_id' => $owner->id, 'visibility' => 'followers']);
        $review = $list->reviews()->create(['review' => 'Followers text', 'visibility' => 'followers']);
        $viewer->notifyNow(new ReviewActivity('franchise', $review->id, $owner->id, 'like'));
        $this->actingAs($viewer, 'sanctum')->postJson("/api/v1/anime/lists/{$list->id}/favorite")->assertOk();
        $favorite = $this->postJson("/api/v1/reviews/franchise/{$review->id}/favorite")->assertOk()->json('data.favorite_id');
        $this->postJson("/api/v1/reviews/franchise/{$review->id}/share")->assertOk();
        $this->postJson("/api/v1/reviews/franchise/{$review->id}/comments", ['body' => 'A comment'])->assertCreated();
        $this->getJson('/api/v1/notifications')->assertJsonPath('total', 1);
        $this->getJson('/api/v1/me/favorites/catalog')->assertJsonPath('meta.total', 1);
        $this->deleteJson("/api/v1/users/{$owner->id}/follow")->assertOk();
        $this->getJson('/api/v1/notifications')->assertJsonPath('total', 0);
        $this->getJson('/api/v1/me/favorites/texts')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/me/favorites/catalog')->assertJsonPath('meta.total', 0);
        $this->deleteJson("/api/v1/me/favorites/texts/{$favorite}")->assertOk();
        $this->assertDatabaseCount('review_comments', 1);
    }

    public function test_requests_paginate_stably_and_suspension_preserves_pending_state(): void
    {
        $owner = $this->user(['visibility' => 'private']);
        $requests = FollowRequest::factory()->count(26)->create(['target_id' => $owner->id]);
        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/me/follow-requests')->assertOk()->assertJsonPath('total', 26)->assertJsonCount(25, 'data')->assertJsonPath('data.0.id', $requests->last()->id);
        $this->getJson('/api/v1/me/follow-requests?page=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $requests->first()->id);
        $last = $requests->last();
        $requester = $last->requester;
        $requester->forceFill(['suspended_at' => now()])->save();
        $this->getJson('/api/v1/me/follow-requests')->assertJsonPath('total', 25);
        $this->patchJson("/api/v1/follow-requests/{$last->id}", ['decision' => 'accepted'])->assertNotFound();
        $this->assertDatabaseHas('follow_requests', ['id' => $last->id]);
        $requester->forceFill(['suspended_at' => null])->save();
        $this->patchJson("/api/v1/follow-requests/{$last->id}", ['decision' => 'accepted'])->assertOk();
        $this->assertDatabaseHas('follows', ['follower_id' => $requester->id, 'following_id' => $owner->id]);
    }

    public function test_new_relationship_endpoints_require_authentication_and_verified_email(): void
    {
        $owner = $this->user(['visibility' => 'private']);
        $viewer = $this->user();
        $request = FollowRequest::create(['requester_id' => $viewer->id, 'target_id' => $owner->id]);
        $this->getJson('/api/v1/me/follow-requests')->assertUnauthorized();
        $this->patchJson("/api/v1/follow-requests/{$request->id}", ['decision' => 'accepted'])->assertUnauthorized();
        $owner->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($owner, 'sanctum')->patchJson("/api/v1/follow-requests/{$request->id}", ['decision' => 'accepted'])->assertForbidden();
        $this->deleteJson("/api/v1/me/followers/{$viewer->id}")->assertForbidden();
        $this->assertDatabaseHas('follow_requests', ['id' => $request->id]);
    }

    public function test_request_collections_do_not_add_queries_per_item(): void
    {
        $owner = $this->user(['visibility' => 'private']);
        FollowRequest::factory()->create(['target_id' => $owner->id]);
        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/me/follow-requests')->assertOk();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/v1/me/follow-requests')->assertOk();
        $one = count(DB::getQueryLog());
        FollowRequest::factory()->count(5)->create(['target_id' => $owner->id]);
        DB::flushQueryLog();
        $this->getJson('/api/v1/me/follow-requests')->assertJsonPath('total', 6);
        $many = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame($one, $many);
    }
}
