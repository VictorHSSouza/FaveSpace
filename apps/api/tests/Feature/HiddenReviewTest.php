<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\HiddenReviewController;
use App\Models\Anime;
use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HiddenReviewTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    private function user(): User
    {
        return User::factory()->create()->assignRole('user');
    }

    private function franchise(): Franchise
    {
        return Anime::factory()->create(['source' => 'jikan'])->franchise;
    }

    public function test_hiding_is_personal_idempotent_and_reaches_the_session(): void
    {
        [$ana, $bia] = [$this->user(), $this->user()];
        [$first, $second] = [$this->franchise(), $this->franchise()];
        $this->actingAs($ana, 'sanctum');
        $this->getJson('/api/v1/user')->assertJsonPath('hidden_review_franchise_ids', []);
        foreach ([$first, $second, $first] as $franchise) {
            $this->putJson("/api/v1/me/hidden-reviews/{$franchise->id}")->assertNoContent();
        }
        $this->getJson('/api/v1/user')->assertJsonPath('hidden_review_franchise_ids', [$first->id, $second->id]);
        $this->getJson('/api/v1/me/hidden-reviews')->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.id', $second->id)->assertJsonPath('data.1.title', $first->title);

        $this->actingAs($bia, 'sanctum');
        $this->deleteJson("/api/v1/me/hidden-reviews/{$first->id}")->assertNoContent();
        $this->getJson('/api/v1/me/hidden-reviews')->assertJsonPath('total', 0);

        $this->actingAs($ana, 'sanctum')->deleteJson("/api/v1/me/hidden-reviews/{$first->id}")->assertNoContent();
        $this->getJson('/api/v1/user')->assertJsonPath('hidden_review_franchise_ids', [$second->id]);
    }

    public function test_unknown_franchises_and_the_limit_are_refused(): void
    {
        $ana = $this->user();
        $this->putJson('/api/v1/me/hidden-reviews/1')->assertUnauthorized();
        $this->actingAs($ana, 'sanctum')->putJson('/api/v1/me/hidden-reviews/999999')->assertNotFound();

        $now = now();
        DB::table('franchises')->insert(array_map(fn (int $i) => ['source' => 'jikan', 'title' => "Anime {$i}", 'created_at' => $now, 'updated_at' => $now], range(1, HiddenReviewController::MAX)));
        DB::table('hidden_review_franchises')->insertUsing(['user_id', 'franchise_id'], DB::table('franchises')->selectRaw('?, id', [$ana->id]));
        $extra = $this->franchise();
        $this->putJson("/api/v1/me/hidden-reviews/{$extra->id}")->assertUnprocessable();
    }

    public function test_the_review_page_tells_which_franchise_it_is_about(): void
    {
        $ana = $this->user();
        $franchise = $this->franchise();
        $list = FranchiseList::factory()->public()->create(['user_id' => $this->user()->id, 'franchise_id' => $franchise->id]);
        $this->actingAs($list->user, 'sanctum')->patchJson("/api/v1/anime/lists/{$list->id}", ['review' => 'O final surpreende.', 'review_visibility' => 'public', 'expected_review_id' => null])->assertOk();
        $review = $list->fresh()->reviews()->firstOrFail();

        $this->actingAs($ana, 'sanctum')->putJson("/api/v1/me/hidden-reviews/{$franchise->id}")->assertNoContent();
        $this->getJson("/api/v1/reviews/franchise/{$review->id}")->assertOk()
            ->assertJsonPath('data.franchise_id', $franchise->id)->assertJsonPath('data.contains_spoilers', false);
    }
}
