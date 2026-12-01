<?php

namespace Tests\Feature;

use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TasteCompatibilityTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_identical_scores_on_ten_animes_are_fully_compatible(): void
    {
        [$me, $other] = [$this->user(), $this->user()];
        foreach (range(1, 10) as $score) {
            $franchise = Franchise::factory()->create();
            $this->rate($me, $franchise, $score);
            $this->rate($other, $franchise, $score);
        }

        $this->actingAs($me, 'sanctum')->getJson("/api/v1/users/{$other->id}/compatibility")->assertOk()
            ->assertJsonPath('data.percent', 100)
            ->assertJsonPath('data.common_count', 10)
            ->assertJsonCount(3, 'data.agreements')
            ->assertJsonPath('data.agreements.0.my_score', 10)
            ->assertJsonPath('data.disagreement', null);
    }

    public function test_few_animes_in_common_pull_the_percentage_toward_fifty(): void
    {
        [$me, $other] = [$this->user(), $this->user()];
        foreach ([[9, 7], [8, 6], [6, 8]] as [$mine, $theirs]) {
            $franchise = Franchise::factory()->create();
            $this->rate($me, $franchise, $mine);
            $this->rate($other, $franchise, $theirs);
        }
        $this->rate($me, Franchise::factory()->create(), 10);

        // Diferença média 2 → 80% de semelhança, com 3/10 de confiança → 50 + 30 × 0,3 = 59.
        $this->actingAs($me, 'sanctum')->getJson("/api/v1/users/{$other->id}/compatibility")->assertOk()
            ->assertJsonPath('data.percent', 59)
            ->assertJsonPath('data.common_count', 3)
            ->assertJsonPath('data.disagreement.difference', 2);
    }

    public function test_only_visible_scored_entries_count(): void
    {
        [$me, $other] = [$this->user(), $this->user()];
        foreach (['public', 'public', 'private'] as $visibility) {
            $franchise = Franchise::factory()->create();
            $this->rate($me, $franchise, 8);
            $this->rate($other, $franchise, 8, $visibility);
        }
        $unscored = Franchise::factory()->create();
        $this->rate($me, $unscored, 8);
        FranchiseList::factory()->create(['user_id' => $other->id, 'franchise_id' => $unscored->id, 'visibility' => 'public']);

        $this->actingAs($me, 'sanctum')->getJson("/api/v1/users/{$other->id}/compatibility")->assertOk()
            ->assertJsonPath('data.percent', null)
            ->assertJsonPath('data.common_count', 2)
            ->assertJsonPath('data.agreements', []);
    }

    public function test_self_blocked_and_suspended_profiles_have_no_compatibility(): void
    {
        $me = $this->user();
        $blocked = $this->user();
        $suspended = $this->user();
        $suspended->forceFill(['suspended_at' => now()])->save();
        DB::table('user_blocks')->insert(['blocker_id' => $blocked->id, 'blocked_id' => $me->id]);

        $this->actingAs($me, 'sanctum');
        $this->getJson("/api/v1/users/{$me->id}/compatibility")->assertNotFound();
        $this->getJson("/api/v1/users/{$blocked->id}/compatibility")->assertNotFound();
        $this->getJson("/api/v1/users/{$suspended->id}/compatibility")->assertNotFound();
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    private function rate(User $user, Franchise $franchise, float $score, string $visibility = 'public'): FranchiseList
    {
        return FranchiseList::factory()->create([
            'user_id' => $user->id, 'franchise_id' => $franchise->id, 'score' => $score, 'visibility' => $visibility,
        ]);
    }
}
