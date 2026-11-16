<?php

namespace Tests\Feature;

use App\Models\AnimeVideo;
use App\Models\CloseFriendMembership;
use App\Models\FollowRequest;
use App\Models\FranchiseList;
use App\Models\User;
use App\Notifications\ReviewActivity;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AudiencePrivacyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public static function audiences(): array
    {
        return [
            'public stranger' => ['public', 'none', true],
            'private stranger' => ['private', 'none', false],
            'friends one-way follow' => ['friends', 'following', false],
            'friends mutual' => ['friends', 'mutual', true],
            'close mutual is insufficient' => ['close_friends', 'mutual', false],
            'close pending' => ['close_friends', 'pending', false],
            'close includes effective follow' => ['close_friends', 'close', true],
            'close does not replace reciprocity' => ['friends', 'close', false],
            'private excludes close' => ['private', 'close', false],
        ];
    }

    #[DataProvider('audiences')]
    public function test_list_review_and_video_share_the_audience_rule(string $audience, string $relationship, bool $allowed): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $viewer->assignRole('user');
        $list = FranchiseList::factory()->create(['user_id' => $owner->id, 'visibility' => $audience]);
        $review = $list->reviews()->create(['review' => 'Audience test', 'visibility' => $audience]);
        $video = AnimeVideo::factory()->create(['user_id' => $owner->id, 'visibility' => $audience]);
        if (in_array($relationship, ['following', 'mutual'], true)) {
            $viewer->following()->attach($owner->id);
        }
        if ($relationship === 'mutual') {
            $owner->following()->attach($viewer->id);
        }
        if ($relationship === 'close') {
            CloseFriendMembership::factory()->create(['owner_id' => $owner->id, 'member_id' => $viewer->id]);
        }
        if ($relationship === 'pending') {
            FollowRequest::create(['requester_id' => $viewer->id, 'target_id' => $owner->id]);
        }
        $this->actingAs($viewer, 'sanctum');
        $this->getJson("/api/v1/anime/lists/{$list->id}")->assertStatus($allowed ? 200 : 403);
        $this->getJson("/api/v1/reviews/franchise/{$review->id}")->assertStatus($allowed ? 200 : 404);
        $this->getJson("/api/v1/anime/videos/{$video->id}")->assertStatus($allowed ? 200 : 403);
        $this->getJson("/api/v1/anime/users/{$owner->id}/lists")->assertOk()->assertJsonPath('meta.total', $allowed ? 1 : 0);
    }

    public function test_profile_caps_content_but_public_comments_keep_review_audience(): void
    {
        $owner = User::factory()->create(['visibility' => 'private', 'bio' => 'Secret biography']);
        $owner->assignRole('user');
        $viewer = User::factory()->create();
        $viewer->assignRole('user');
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id]);
        $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/profile/{$owner->id}")->assertOk()
            ->assertJsonPath('data.can_view_content', false)->assertJsonMissingPath('data.bio')->assertJsonMissingPath('data.followers_count');
        $this->getJson("/api/v1/users/{$owner->id}/followers")->assertNotFound();
        $this->getJson("/api/v1/anime/lists/{$list->id}")->assertForbidden();
        $publicList = FranchiseList::factory()->public()->create(['user_id' => $viewer->id]);
        $review = $publicList->reviews()->create(['review' => 'Public opinion', 'visibility' => 'public']);
        $this->actingAs($owner, 'sanctum')->postJson("/api/v1/reviews/franchise/{$review->id}/comments", ['body' => 'Public comment'])->assertCreated();
        $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/reviews/franchise/{$review->id}/comments")->assertOk()->assertJsonPath('data.0.body', 'Public comment');
    }

    public function test_restricted_favorites_shares_and_saved_texts_disappear_after_access_loss(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $viewer = User::factory()->create();
        $viewer->assignRole('user');
        $list = FranchiseList::factory()->create(['user_id' => $owner->id, 'visibility' => 'close_friends']);
        $review = $list->reviews()->create(['review' => 'Friends review', 'visibility' => 'close_friends']);
        $membership = CloseFriendMembership::factory()->create(['owner_id' => $owner->id, 'member_id' => $viewer->id, 'accepted_at' => now()]);
        $this->actingAs($viewer, 'sanctum')->postJson("/api/v1/anime/lists/{$list->id}/favorite")->assertOk();
        $this->postJson("/api/v1/reviews/franchise/{$review->id}/share")->assertOk();
        $favorite = $this->postJson("/api/v1/reviews/franchise/{$review->id}/favorite")->assertOk()->json('data.favorite_id');
        $catalog = $this->getJson('/api/v1/me/favorites/catalog')->assertJsonPath('meta.total', 1)->json('data.0.id');
        $membership->delete();
        $this->getJson('/api/v1/me/favorites/catalog')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/me/favorites/texts')->assertJsonPath('meta.total', 0);
        $this->deleteJson("/api/v1/me/favorites/catalog/{$catalog}")->assertOk();
        $this->deleteJson("/api/v1/me/favorites/texts/{$favorite}")->assertOk();
        $this->assertDatabaseMissing('catalog_favorites', ['id' => $catalog]);
    }

    public function test_conflicting_legacy_visibility_is_rejected(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $list = FranchiseList::factory()->create(['user_id' => $owner->id]);
        $this->actingAs($owner, 'sanctum')->patchJson("/api/v1/anime/lists/{$list->id}", ['visibility' => 'friends', 'is_public' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('visibility');
        $this->assertSame('private', $list->fresh()->visibility);
    }

    public function test_notifications_recheck_profile_relationship_and_suspension_without_destroying_membership(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $viewer = User::factory()->create();
        $viewer->assignRole('user');
        $list = FranchiseList::factory()->create(['user_id' => $owner->id, 'visibility' => 'close_friends']);
        $review = $list->reviews()->create(['review' => 'Restricted', 'visibility' => 'close_friends']);
        $membership = CloseFriendMembership::factory()->accepted()->create(['owner_id' => $owner->id, 'member_id' => $viewer->id]);
        $viewer->notifyNow(new ReviewActivity('franchise', $review->id, $owner->id, 'like'));
        $notification = $viewer->notifications()->first();
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('total', 1);
        $owner->update(['visibility' => 'private']);
        $this->getJson('/api/v1/notifications')->assertJsonPath('total', 1);
        $this->patchJson('/api/v1/notifications/'.$notification->id)->assertOk();
        $owner->update(['visibility' => 'public']);
        $owner->forceFill(['suspended_at' => now()])->save();
        $this->getJson('/api/v1/notifications')->assertJsonPath('total', 0);
        $this->assertDatabaseHas('close_friend_memberships', ['id' => $membership->id]);
        $owner->forceFill(['suspended_at' => null])->save();
        $this->getJson('/api/v1/notifications')->assertJsonPath('total', 1);
        $membership->delete();
        $this->getJson('/api/v1/notifications')->assertJsonPath('total', 0);
        $this->assertDatabaseHas('notifications', ['id' => $notification->id]);
    }

    public function test_mutual_follows_and_close_membership_are_independent_access_paths(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $viewer->assignRole('user');
        $list = FranchiseList::factory()->create(['user_id' => $owner->id, 'visibility' => 'friends']);
        $owner->following()->attach($viewer->id);
        $viewer->following()->attach($owner->id);
        $membership = CloseFriendMembership::factory()->accepted()->create(['owner_id' => $owner->id, 'member_id' => $viewer->id]);
        $membership->delete();
        $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/anime/lists/{$list->id}")->assertOk();
        $list->update(['visibility' => 'close_friends']);
        $this->getJson("/api/v1/anime/lists/{$list->id}")->assertForbidden();
        CloseFriendMembership::factory()->accepted()->create(['owner_id' => $owner->id, 'member_id' => $viewer->id]);
        $owner->following()->detach($viewer->id);
        $this->getJson("/api/v1/anime/lists/{$list->id}")->assertOk();
        $viewer->following()->detach($owner->id);
        $this->getJson("/api/v1/anime/lists/{$list->id}")->assertForbidden();
    }

    public function test_list_and_profile_collections_do_not_add_queries_per_item(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $viewer->assignRole('user');
        CloseFriendMembership::factory()->accepted()->create(['owner_id' => $owner->id, 'member_id' => $viewer->id]);
        FranchiseList::factory()->create(['user_id' => $owner->id, 'visibility' => 'close_friends']);
        $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/anime/users/{$owner->id}/lists")->assertOk();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson("/api/v1/anime/users/{$owner->id}/lists")->assertOk();
        $one = count(DB::getQueryLog());
        FranchiseList::factory()->count(5)->create(['user_id' => $owner->id, 'visibility' => 'close_friends']);
        DB::flushQueryLog();
        $this->getJson("/api/v1/anime/users/{$owner->id}/lists")->assertOk()->assertJsonPath('meta.total', 6);
        $many = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame($one, $many);
    }
}
