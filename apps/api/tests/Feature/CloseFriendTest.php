<?php

namespace Tests\Feature;

use App\Models\CloseFriendMembership;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CloseFriendTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_membership_is_directional_idempotent_and_revocable(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $viewer = User::factory()->create();
        $viewer->assignRole('user');
        $viewer->following()->attach($owner->id);
        $list = FranchiseList::factory()->create(['user_id' => $owner->id, 'visibility' => 'close_friends']);
        $reverse = FranchiseList::factory()->create(['user_id' => $viewer->id, 'visibility' => 'close_friends']);
        $id = $this->actingAs($owner, 'sanctum')->postJson("/api/v1/users/{$viewer->id}/close-friends")->assertCreated()->json('data.id');
        $this->postJson("/api/v1/users/{$viewer->id}/close-friends")->assertOk()->assertJsonPath('data.id', $id);
        $this->assertDatabaseCount('close_friend_memberships', 1);
        $this->assertDatabaseCount('notifications', 0);
        $this->getJson('/api/v1/me/close-friends')->assertJsonPath('total', 1);
        $this->getJson("/api/v1/anime/lists/{$reverse->id}")->assertForbidden();
        $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/anime/lists/{$list->id}")->assertOk();
        $this->deleteJson("/api/v1/close-friends/{$id}")->assertOk();
        $this->getJson("/api/v1/anime/lists/{$list->id}")->assertForbidden();
    }

    public function test_blocks_remove_both_directions_and_unverified_accounts_cannot_add(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $viewer = User::factory()->create();
        $viewer->assignRole('user');
        CloseFriendMembership::factory()->create(['owner_id' => $owner->id, 'member_id' => $viewer->id]);
        CloseFriendMembership::factory()->create(['owner_id' => $viewer->id, 'member_id' => $owner->id]);
        $this->actingAs($owner, 'sanctum')->postJson("/api/v1/users/{$viewer->id}/block")->assertOk();
        $this->assertDatabaseCount('close_friend_memberships', 0);
        $this->assertDatabaseCount('follows', 0);
        $this->deleteJson("/api/v1/users/{$viewer->id}/block")->assertOk();
        $this->assertDatabaseCount('close_friend_memberships', 0);
        $owner->forceFill(['email_verified_at' => null])->save();
        $this->postJson("/api/v1/users/{$viewer->id}/close-friends")->assertForbidden();
    }

    public function test_third_party_cannot_delete_membership_and_legacy_invites_return_gone(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $third = User::factory()->create();
        $membership = CloseFriendMembership::factory()->create(['owner_id' => $owner->id, 'member_id' => $viewer->id]);
        $this->actingAs($third, 'sanctum')->deleteJson("/api/v1/close-friends/{$membership->id}")->assertNotFound();
        $this->patchJson("/api/v1/close-friend-invitations/{$membership->id}", ['decision' => 'accepted'])->assertStatus(410);
        $this->getJson('/api/v1/me/close-friend-invitations')->assertStatus(410);
        $this->actingAs($viewer, 'sanctum')->deleteJson("/api/v1/close-friends/{$membership->id}")->assertOk();
    }
}
