<?php

namespace Tests\Feature;

use App\Models\AnimeList;
use App\Models\AnimeListStatus;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewVersionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesAndPermissionsSeeder::class, AnimeListStatusSeeder::class]);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_list_patch_saves_form_atomically_and_versions_only_text_changes(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id]);
        $completed = AnimeListStatus::where('status', 'Completed')->value('id');
        $first = $this->actingAs($owner, 'sanctum')->patchJson("/api/v1/anime/lists/{$list->id}", [
            'score' => 9, 'status_id' => $completed, 'review' => 'First opinion', 'expected_review_id' => null,
        ])->assertOk()->assertJsonPath('data.needs_review', false)->json('data.reviews.0.id');
        $this->assertDatabaseHas('franchise_lists', ['id' => $list->id, 'score' => 9, 'status_id' => $completed]);
        $this->patchJson("/api/v1/anime/lists/{$list->id}", ['score' => 8])->assertOk();
        $this->patchJson("/api/v1/anime/lists/{$list->id}", ['review' => 'First opinion', 'expected_review_id' => $first])->assertOk();
        $this->assertDatabaseCount('franchise_list_reviews', 1);
        $this->patchJson("/api/v1/anime/lists/{$list->id}", ['review_visibility' => 'private'])->assertOk();
        $this->assertDatabaseCount('franchise_list_reviews', 1);
        $second = $this->patchJson("/api/v1/anime/lists/{$list->id}", ['review' => 'Second opinion', 'expected_review_id' => $first])
            ->assertOk()->assertJsonPath('data.reviews.0.version_number', 2)->assertJsonPath('data.reviews.0.visibility', 'private')->json('data.reviews.0.id');
        $this->patchJson("/api/v1/anime/lists/{$list->id}", ['review' => 'Stale opinion', 'expected_review_id' => $first, 'score' => 1])->assertConflict();
        $this->assertSame(8.0, $list->fresh()->score);
        $this->patchJson("/api/v1/anime/lists/{$list->id}", ['review' => 'Missing cursor'])->assertUnprocessable()->assertJsonValidationErrors('expected_review_id');
        $this->patchJson("/api/v1/anime/lists/{$list->id}", ['review' => null, 'expected_review_id' => $second])->assertOk()->assertJsonPath('data.reviews.0.id', $second);
        $this->deleteJson("/api/v1/anime/lists/{$list->id}/reviews/{$second}")->assertUnprocessable();
        $this->assertDatabaseCount('franchise_list_reviews', 2);
    }

    public function test_completed_validation_rolls_back_score_status_and_history_settings(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $list = FranchiseList::factory()->create(['user_id' => $owner->id, 'score' => 5, 'status_id' => null]);
        $completed = AnimeListStatus::where('status', 'Completed')->value('id');
        $this->actingAs($owner, 'sanctum')->patchJson("/api/v1/anime/lists/{$list->id}", ['score' => 10, 'status_id' => $completed, 'history_visibility' => 'public'])
            ->assertUnprocessable()->assertJsonValidationErrors('review');
        $this->assertSame(5.0, $list->fresh()->score);
        $this->assertNull($list->fresh()->status_id);
        $this->assertSame('private', $list->reviewPublication()->first()->history_visibility);
        $list->forceFill(['status_id' => $completed])->save();
        $this->patchJson("/api/v1/anime/lists/{$list->id}", ['score' => 7])->assertOk()->assertJsonPath('data.needs_review', true);
        $this->patchJson("/api/v1/anime/lists/{$list->id}", ['status_id' => $completed])->assertUnprocessable();
    }

    public function test_old_public_version_survives_private_current_but_history_gate_applies_to_direct_access(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $viewer = User::factory()->create();
        $viewer->assignRole('user');
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id]);
        $old = $list->reviews()->create(['review' => 'Previous public text', 'visibility' => 'public']);
        $comment = $old->comments()->create(['user_id' => $viewer->id, 'body' => 'Original comment']);
        $this->actingAs($owner, 'sanctum')->patchJson("/api/v1/anime/lists/{$list->id}", ['review' => 'Current private text', 'review_visibility' => 'private', 'expected_review_id' => $old->id])->assertOk();
        $viewer->following()->attach($owner->id);
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/feed')->assertOk()->assertJsonPath('data.0.review', null);
        $this->getJson("/api/v1/anime/lists/{$list->id}")->assertOk()->assertJsonCount(0, 'data.reviews');
        $this->getJson("/api/v1/anime/lists/{$list->id}/history/reviews")->assertOk()->assertJsonPath('total', 1);
        $this->getJson("/api/v1/reviews/franchise/{$old->id}")->assertOk()->assertJsonPath('data.is_current', false);
        $this->actingAs($owner, 'sanctum')->patchJson("/api/v1/anime/lists/{$list->id}", ['history_visibility' => 'private', 'visibility' => 'private'])->assertOk();
        $this->assertSame('public', $old->fresh()->visibility);
        $this->actingAs($owner, 'sanctum')->patchJson("/api/v1/anime/lists/{$list->id}", ['visibility' => 'public'])->assertOk();
        $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/reviews/franchise/{$old->id}")->assertNotFound();
        $this->getJson("/api/v1/reviews/franchise/{$old->id}/comments")->assertNotFound();
        $this->assertDatabaseHas('review_comments', ['id' => $comment->id]);
    }

    public function test_season_review_is_optional_and_deleting_current_does_not_select_an_old_version(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id, 'status_id' => null]);
        $season = AnimeList::factory()->create(['franchise_list_id' => $list->id]);
        $completed = AnimeListStatus::where('status', 'Completed')->value('id');
        $this->actingAs($owner, 'sanctum')->patchJson("/api/v1/anime/lists/{$list->id}/seasons/{$season->id}", ['status_id' => $completed])->assertOk();
        $a = $season->reviews()->create(['review' => 'A', 'visibility' => 'public']);
        $b = $season->reviews()->create(['review' => 'B', 'visibility' => 'public']);
        $this->deleteJson("/api/v1/anime/lists/{$list->id}/seasons/{$season->id}/reviews/{$b->id}")->assertOk();
        $this->assertNull($season->reviewPublication()->first()->currentId());
        $this->assertDatabaseHas('anime_list_reviews', ['id' => $a->id]);
    }
}
