<?php

namespace Tests\Feature;

use App\Models\Character;
use App\Models\Collection;
use App\Models\Franchise;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CollectionTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_owner_builds_orders_and_annotates_a_collection(): void
    {
        $owner = $this->user();
        [$a, $b, $c] = Franchise::factory()->count(3)->create()->all();

        $id = $this->actingAs($owner, 'sanctum')->postJson('/api/v1/collections', ['title' => 'Animes para chorar', 'kind' => 'anime'])
            ->assertCreated()->assertJsonPath('data.visibility', 'public')->assertJsonPath('data.is_mine', true)->json('data.id');
        foreach ([$a, $b, $c] as $franchise) {
            $this->postJson("/api/v1/collections/{$id}/items", ['franchise_id' => $franchise->id])->assertCreated();
        }
        $this->postJson("/api/v1/collections/{$id}/items", ['franchise_id' => $a->id])->assertUnprocessable();
        $this->postJson("/api/v1/collections/{$id}/items", ['character_id' => Character::factory()->create()->id])->assertUnprocessable();

        $items = $this->getJson("/api/v1/collections/{$id}")->assertOk()->json('data.items');
        $this->assertSame([$a->id, $b->id, $c->id], array_column(array_column($items, 'franchise'), 'id'));

        $this->putJson("/api/v1/collections/{$id}/items/order", ['item_ids' => [$items[2]['id'], $items[0]['id'], $items[1]['id']]])->assertOk();
        $this->putJson("/api/v1/collections/{$id}/items/order", ['item_ids' => [$items[0]['id']]])->assertUnprocessable();
        $this->patchJson("/api/v1/collections/{$id}/items/{$items[0]['id']}", ['note' => 'Chorei no episódio 10'])->assertOk()->assertJsonPath('data.note', 'Chorei no episódio 10');
        $this->deleteJson("/api/v1/collections/{$id}/items/{$items[1]['id']}")->assertOk();

        $this->getJson("/api/v1/collections/{$id}")
            ->assertJsonPath('data.items_count', 2)
            ->assertJsonPath('data.items.0.franchise.id', $c->id)
            ->assertJsonPath('data.items.0.position', 1)
            ->assertJsonPath('data.items.1.position', 2)
            ->assertJsonPath('data.items.1.note', 'Chorei no episódio 10');
    }

    public function test_others_follow_and_comment_but_cannot_edit(): void
    {
        $owner = $this->user();
        $fan = $this->user();
        $collection = $this->collection($owner, 'character');
        $this->actingAs($owner, 'sanctum')->postJson("/api/v1/collections/{$collection->id}/items", ['character_id' => Character::factory()->create()->id])->assertCreated();

        $this->actingAs($fan, 'sanctum');
        $this->patchJson("/api/v1/collections/{$collection->id}", ['title' => 'Minha agora'])->assertNotFound();
        $this->postJson("/api/v1/collections/{$collection->id}/follow")->assertOk()->assertJsonPath('data.followers_count', 1);
        $commentId = $this->postJson("/api/v1/collections/{$collection->id}/comments", ['body' => 'Lista perfeita!'])->assertCreated()->json('data.id');
        $this->getJson("/api/v1/collections/{$collection->id}")->assertJsonPath('data.viewer_follows', true)->assertJsonPath('data.comments_count', 1);
        $this->getJson('/api/v1/collections?scope=popular')->assertJsonPath('data.0.id', $collection->id)->assertJsonCount(1, 'data.0.covers');

        $this->actingAs($owner, 'sanctum')->postJson("/api/v1/collections/{$collection->id}/follow")->assertUnprocessable();
        $this->deleteJson("/api/v1/collection-comments/{$commentId}")->assertOk();
        $this->getJson("/api/v1/collections/{$collection->id}/comments")->assertJsonPath('total', 0);
    }

    public function test_visibility_and_blocks_hide_collections(): void
    {
        $owner = $this->user();
        $friend = $this->user();
        $stranger = $this->user();
        $friend->following()->attach($owner->id);
        $owner->following()->attach($friend->id);
        $private = $this->collection($owner, 'anime', 'private');
        $friends = $this->collection($owner, 'anime', 'friends');

        $this->actingAs($friend, 'sanctum')->getJson("/api/v1/collections/{$friends->id}")->assertOk();
        $this->getJson("/api/v1/collections/{$private->id}")->assertNotFound();
        $this->getJson("/api/v1/users/{$owner->id}/collections")->assertJsonPath('total', 1);
        $this->actingAs($stranger, 'sanctum')->getJson("/api/v1/collections/{$friends->id}")->assertNotFound();
        $this->actingAs($owner, 'sanctum')->getJson('/api/v1/collections?scope=mine')->assertJsonPath('total', 2);

        DB::table('user_blocks')->insert(['blocker_id' => $owner->id, 'blocked_id' => $friend->id]);
        $this->actingAs($friend, 'sanctum')->getJson("/api/v1/collections/{$friends->id}")->assertNotFound();
    }

    public function test_mine_scope_marks_collections_that_already_have_the_item(): void
    {
        $owner = $this->user();
        $franchise = Franchise::factory()->create();
        $with = $this->collection($owner);
        $without = $this->collection($owner);
        $this->actingAs($owner, 'sanctum')->postJson("/api/v1/collections/{$with->id}/items", ['franchise_id' => $franchise->id])->assertCreated();

        $data = collect($this->getJson("/api/v1/collections?scope=mine&kind=anime&contains={$franchise->id}")->assertOk()->json('data'))->keyBy('id');
        $this->assertTrue($data[$with->id]['contains_item']);
        $this->assertFalse($data[$without->id]['contains_item']);
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    private function collection(User $owner, string $kind = 'anime', string $visibility = 'public'): Collection
    {
        return Collection::create(['user_id' => $owner->id, 'title' => 'Coleção '.fake()->unique()->numberBetween(1, 9999), 'kind' => $kind, 'visibility' => $visibility]);
    }
}
