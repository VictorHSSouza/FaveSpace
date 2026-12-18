<?php

namespace Tests\Feature;

use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function user(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole('user');

        return $user;
    }

    public function test_finds_people_by_name_or_username_with_their_follow_state(): void
    {
        $viewer = $this->user(['name' => 'Marina Viewer', 'username' => 'viewer']);
        $public = $this->user(['name' => 'Marina Okada', 'username' => 'marina']);
        $private = $this->user(['name' => 'Lucas Tanaka', 'username' => 'lucas_mar', 'visibility' => 'private', 'bio' => 'Hidden']);
        $this->user(['name' => 'Rafael Lima', 'username' => 'rafa']);
        $this->user(['name' => 'Mariana Suspensa', 'username' => 'suspended', 'suspended_at' => now()]);
        $this->actingAs($viewer, 'sanctum')->postJson("/api/v1/users/{$public->id}/follow")->assertOk();

        $this->getJson('/api/v1/users/search?q=MAR')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $private->id)
            ->assertJsonPath('data.0.can_view_content', false)
            ->assertJsonMissingPath('data.0.bio')
            ->assertJsonPath('data.1.id', $public->id)
            ->assertJsonPath('data.1.viewer_follows', true);
        $this->getJson('/api/v1/users/search?q=@rafa')->assertOk()->assertJsonPath('data.0.username', 'rafa');
        $this->getJson('/api/v1/users/search?q=%25')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/users/search')->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public function test_results_show_compatibility_and_only_covers_the_viewer_can_see(): void
    {
        $me = $this->user(['name' => 'Eu', 'username' => 'eu']);
        $open = $this->user(['name' => 'Aberta Sato', 'username' => 'aberta']);
        $closed = $this->user(['name' => 'Fechada Sato', 'username' => 'fechada', 'visibility' => 'private']);
        $franchises = Franchise::factory()->count(4)->create(['source' => config('services.anime.provider')]);
        foreach ($franchises->take(3) as $index => $franchise) {
            FranchiseList::create(['user_id' => $me->id, 'franchise_id' => $franchise->id, 'score' => 8, 'visibility' => 'public']);
            FranchiseList::create(['user_id' => $open->id, 'franchise_id' => $franchise->id, 'score' => 8 + $index * 0.5, 'visibility' => 'public']);
            FranchiseList::create(['user_id' => $closed->id, 'franchise_id' => $franchise->id, 'score' => 9, 'visibility' => 'public']);
        }
        FranchiseList::create(['user_id' => $open->id, 'franchise_id' => $franchises[3]->id, 'score' => 10, 'visibility' => 'private']);

        $people = collect($this->actingAs($me, 'sanctum')->getJson('/api/v1/users/search?q=sato')->assertOk()->json('data'))->keyBy('id');

        $this->assertSame(3, $people[$open->id]['compatibility']['common_count']);
        $this->assertSame([$franchises[2]->id, $franchises[1]->id, $franchises[0]->id], array_column($people[$open->id]['favorites'], 'id'));
        $this->assertSame(['percent' => null, 'common_count' => 0], $people[$closed->id]['compatibility']);
        $this->assertSame([], $people[$closed->id]['favorites']);
        $this->getJson("/api/v1/profile/{$open->id}")->assertOk()->assertJsonMissingPath('data.compatibility');
    }

    public function test_hides_people_who_blocked_the_viewer(): void
    {
        $viewer = $this->user();
        $blocker = $this->user(['name' => 'Bloqueio Total']);
        $this->actingAs($blocker, 'sanctum')->postJson("/api/v1/users/{$viewer->id}/block")->assertOk();

        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/users/search?q=bloqueio')->assertOk()->assertJsonCount(0, 'data');
    }
}
