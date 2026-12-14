<?php

namespace Tests\Feature;

use App\Models\FollowRequest;
use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FollowSuggestionTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_suggestions_rank_followers_then_friends_of_friends_then_popular(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $me = $this->user('Eu');
        $ana = $this->user('Ana');
        $bia = $this->user('Bia');
        $fan = $this->user('Fã');
        $two = $this->user('Dois em comum');
        $one = $this->user('Um em comum');
        $popular = $this->user('Popular');
        $loner = $this->user('Sozinho');

        $me->following()->attach([$ana->id, $bia->id]);
        $fan->following()->attach($me->id);
        $ana->following()->attach([$two->id, $one->id]);
        $bia->following()->attach($two->id);
        foreach ([$loner, $fan, $one] as $follower) {
            $follower->following()->attach($popular->id);
        }

        $response = $this->actingAs($me, 'sanctum')->getJson('/api/v1/me/suggestions')->assertOk();

        $this->assertSame(
            [$fan->id, $two->id, $one->id, $popular->id, $loner->id],
            array_column($response->json('data'), 'id'),
        );
        $response->assertJsonPath('data.0.reason.type', 'follows_you')
            ->assertJsonPath('data.1.reason.type', 'mutuals')
            ->assertJsonPath('data.1.reason.mutual_count', 2)
            ->assertJsonPath('data.1.reason.mutuals', [['id' => $ana->id, 'name' => 'Ana'], ['id' => $bia->id, 'name' => 'Bia']])
            ->assertJsonPath('data.3.reason.type', 'popular')
            ->assertJsonPath('data.1.viewer_follows', false);
    }

    public function test_suggestions_skip_followed_requested_blocked_and_suspended_users(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $me = $this->user('Eu');
        $followed = $this->user('Seguido');
        $requested = $this->user('Pedido', ['visibility' => 'private']);
        $blocked = $this->user('Bloqueado');
        $blocker = $this->user('Me bloqueou');
        $suspended = $this->user('Suspenso', ['suspended_at' => now()]);
        $ok = $this->user('Ok');

        $me->following()->attach($followed->id);
        FollowRequest::create(['requester_id' => $me->id, 'target_id' => $requested->id]);
        DB::table('user_blocks')->insert([
            ['blocker_id' => $me->id, 'blocked_id' => $blocked->id],
            ['blocker_id' => $blocker->id, 'blocked_id' => $me->id],
        ]);

        $ids = array_column($this->actingAs($me, 'sanctum')->getJson('/api/v1/me/suggestions')->assertOk()->json('data'), 'id');

        $this->assertSame([$ok->id], $ids);
        $this->assertNotContains($suspended->id, $ids);
    }

    public function test_cards_show_compatibility_and_only_covers_the_viewer_can_see(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $me = $this->user('Eu');
        $open = $this->user('Aberta');
        $closed = $this->user('Fechada', ['visibility' => 'private']);
        $franchises = Franchise::factory()->count(4)->create(['source' => config('services.anime.provider')]);
        foreach ($franchises->take(3) as $index => $franchise) {
            FranchiseList::create(['user_id' => $me->id, 'franchise_id' => $franchise->id, 'score' => 8, 'visibility' => 'public']);
            FranchiseList::create(['user_id' => $open->id, 'franchise_id' => $franchise->id, 'score' => 8 + $index * 0.5, 'visibility' => 'public']);
            FranchiseList::create(['user_id' => $closed->id, 'franchise_id' => $franchise->id, 'score' => 9, 'visibility' => 'public']);
        }
        FranchiseList::create(['user_id' => $open->id, 'franchise_id' => $franchises[3]->id, 'score' => 10, 'visibility' => 'private']);

        $people = collect($this->actingAs($me, 'sanctum')->getJson('/api/v1/me/suggestions')->assertOk()->json('data'))->keyBy('id');

        $this->assertSame(3, $people[$open->id]['compatibility']['common_count']);
        $this->assertNotNull($people[$open->id]['compatibility']['percent']);
        $this->assertSame([$franchises[2]->id, $franchises[1]->id, $franchises[0]->id], array_column($people[$open->id]['favorites'], 'id'));
        $this->assertSame(['percent' => null, 'common_count' => 0], $people[$closed->id]['compatibility']);
        $this->assertSame([], $people[$closed->id]['favorites']);
    }

    private function user(string $name, array $attributes = []): User
    {
        $user = User::factory()->create(['name' => $name, ...$attributes]);
        $user->assignRole('user');

        return $user;
    }
}
