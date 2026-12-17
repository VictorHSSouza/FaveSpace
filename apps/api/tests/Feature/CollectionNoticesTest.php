<?php

namespace Tests\Feature;

use App\Jobs\NotifyCollectionItem;
use App\Models\Character;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Franchise;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\PushNotifier;
use App\Services\PushPreferences;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CollectionNoticesTest extends TestCase
{
    use RefreshDatabase;

    private int $worked = 0;

    private User $ana;

    private User $bia;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan', 'services.frontend_url' => 'https://favespace.test']);
        // O aviso roda na fila, depois da transação: aqui, quando `work` é chamado.
        Queue::fake([NotifyCollectionItem::class]);
        $this->travelTo('2026-12-17 12:00:00');
        [$this->ana, $this->bia] = [$this->user('Ana'), $this->user('Bia')];
    }

    public function test_followers_hear_once_and_the_next_items_are_added_up(): void
    {
        $collection = $this->collection();
        $this->add($collection, 'Monster');
        Queue::assertNothingPushed();
        $this->follow($collection, $this->bia);
        $this->assertSame([], $this->notices($this->bia), 'O que já estava na coleção não é novidade');

        $this->travel(1)->minutes();
        $this->add($collection, 'Frieren');
        $this->travel(1)->minutes();
        $this->add($collection, 'Mushishi');
        [$notice] = $this->notices($this->bia);
        $this->assertSame(['collection_item', $this->ana->id, null], [$notice['kind'], $notice['actor']['id'], $notice['read_at']]);
        $this->assertSame(['id' => $collection->id, 'name' => 'Para chorar', 'title' => 'Frieren', 'title_english' => null, 'more' => 1], $notice['collection']);
        $this->assertCount(1, $this->notices($this->bia));
        $this->assertSame([], $this->notices($this->ana), 'O dono não é avisado');

        $this->travel(7)->hours();
        $this->add($collection, 'Monogatari');
        $notices = $this->notices($this->bia);
        $this->assertSame([['Monogatari', 0], ['Frieren', 1]], array_map(fn (array $item) => [$item['collection']['title'], $item['collection']['more']], $notices));
    }

    public function test_items_taken_out_private_collections_and_blocks_do_not_announce(): void
    {
        $collection = $this->collection();
        $this->follow($collection, $this->bia);
        $item = $this->add($collection, 'Frieren');
        $this->actingAs($this->ana, 'sanctum')->deleteJson("/api/v1/collections/{$collection->id}/items/{$item}")->assertOk();
        $this->assertSame([], $this->notices($this->bia), 'Tirado antes do aviso');

        $this->add($collection, 'Mushishi');
        $collection->update(['visibility' => 'private']);
        $this->assertSame([], $this->notices($this->bia), 'Ficou privada antes do aviso');

        $collection->update(['visibility' => 'public']);
        $kept = $this->add($collection, 'Monster');
        $this->assertCount(1, $this->notices($this->bia));
        // O item do aviso saiu: o aviso mostra o que ficou, e sem nenhum, só a coleção.
        $this->actingAs($this->ana, 'sanctum')->deleteJson("/api/v1/collections/{$collection->id}/items/{$kept}")->assertOk();
        CollectionItem::query()->delete();
        $this->assertSame([null, 0], [$this->notices($this->bia)[0]['collection']['title'], $this->notices($this->bia)[0]['collection']['more']]);

        UserBlock::create(['blocker_id' => $this->ana->id, 'blocked_id' => $this->bia->id]);
        $this->assertSame([], $this->notices($this->bia->fresh()));
        UserBlock::query()->delete();
        $this->assertCount(1, $this->notices($this->bia->fresh()));
        $collection->delete();
        $this->assertSame([], $this->notices($this->bia->fresh()), 'Coleção apagada leva o aviso');
    }

    public function test_unfollowing_stops_the_notices(): void
    {
        $collection = $this->collection();
        $this->follow($collection, $this->bia);
        $this->add($collection, 'Frieren');
        $this->actingAs($this->bia, 'sanctum')->deleteJson("/api/v1/collections/{$collection->id}/follow")->assertOk();
        $this->assertSame([], $this->notices($this->bia));
    }

    public function test_the_device_notice_leaves_the_collection_name_out(): void
    {
        $collection = $this->collection('character');
        $this->follow($collection, $this->bia);
        $character = Character::factory()->create(['source' => 'jikan', 'name' => 'Rem']);
        $this->actingAs($this->ana, 'sanctum')->postJson("/api/v1/collections/{$collection->id}/items", ['character_id' => $character->id])->assertCreated();
        $id = $this->notices($this->bia)[0]['id'];
        $push = fn () => app(PushNotifier::class)->social($this->bia->fresh(), $id, false)['payload']['notification'] ?? null;

        $this->assertSame(['Ana adicionou Rem a uma coleção que você segue', "https://favespace.test/colecoes/{$collection->id}"], [$push()['title'], $push()['navigate']]);
        PushPreferences::update($this->bia, ['hide_names' => true]);
        $this->assertSame('Rem entrou em uma coleção que você segue', $push()['title']);
        PushPreferences::update($this->bia, ['collections' => false]);
        $this->assertNull($push());
    }

    public function test_migration_goes_back_and_forth(): void
    {
        $migration = require database_path('migrations/2026_12_22_100000_add_collection_notices.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('notifications', 'collection_id') || Schema::hasColumn('collection_follows', 'notified_at'));
        $migration->up();
        $this->assertTrue(Schema::hasColumn('notifications', 'collection_id') && Schema::hasColumn('collection_follows', 'notified_at'));
    }

    /** @return list<array<string, mixed>> */
    private function notices(User $user): array
    {
        $jobs = Queue::pushed(NotifyCollectionItem::class)->values();
        foreach ($jobs->slice($this->worked) as $job) {
            app()->call([$job, 'handle']);
        }
        $this->worked = $jobs->count();

        return $this->actingAs($user, 'sanctum')->getJson('/api/v1/notifications')->assertOk()->json('data');
    }

    private function collection(string $kind = 'anime'): Collection
    {
        return Collection::create(['user_id' => $this->ana->id, 'title' => 'Para chorar', 'kind' => $kind, 'visibility' => 'public']);
    }

    private function follow(Collection $collection, User $user): void
    {
        $this->actingAs($user, 'sanctum')->postJson("/api/v1/collections/{$collection->id}/follow")->assertOk();
    }

    private function add(Collection $collection, string $title): int
    {
        $franchise = Franchise::factory()->create(['title' => $title, 'title_english' => null]);

        return $this->actingAs($this->ana, 'sanctum')->postJson("/api/v1/collections/{$collection->id}/items", ['franchise_id' => $franchise->id])->assertCreated()->json('data.id');
    }

    private function user(string $name): User
    {
        return User::factory()->create(['name' => $name, 'email_verified_at' => now()])->assignRole('user');
    }
}
