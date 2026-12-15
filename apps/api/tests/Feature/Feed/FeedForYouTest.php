<?php

namespace Tests\Feature\Feed;

use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FeedForYouTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
        config(['services.anime.provider' => 'jikan']);
        Carbon::setTestNow('2026-12-10 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_new_account_sees_only_public_reviews_from_the_community(): void
    {
        $viewer = $this->user();
        $shown = $this->reviewed($this->user(), 'Vale muito');
        $this->rated($this->user(), 9);
        $this->reviewed($this->user(), 'Só eu', reviewVisibility: 'private');
        $this->reviewed($this->user(visibility: 'private'), 'Perfil fechado');
        // Quem segue o leitor sem ser seguido de volta: "amigos" não vale.
        $fan = $this->user();
        $fan->following()->attach($viewer->id);
        $this->reviewed($fan, 'Para amigos', entryVisibility: 'friends', reviewVisibility: 'friends');
        $blocked = $this->user();
        $this->reviewed($blocked, 'Bloqueado');
        DB::table('user_blocks')->insert(['blocker_id' => $blocked->id, 'blocked_id' => $viewer->id]);
        $this->at('2026-11-01 12:00', fn () => $this->reviewed($this->user(), 'Antiga demais'));
        $this->reviewed($viewer, 'A minha');

        $cards = $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/feed?tab=for_you')->assertOk()->json('data');

        $this->assertSame([$shown->id], collect($cards)->pluck('items.0.entry.id')->all());
        $this->assertSame('community', $cards[0]['reason']);
        $this->assertSame('Vale muito', $cards[0]['items'][0]['entry']['review']);
    }

    public function test_closeness_taste_and_reactions_order_the_cards(): void
    {
        $viewer = $this->user();
        $friend = $this->user();
        $viewer->following()->attach($friend->id);
        $stranger = $this->user();
        $twin = $this->user();
        $popular = $this->user();
        // Mesmo gosto em 5 animes: compatibilidade de 75%.
        foreach (Franchise::factory()->count(5)->create() as $index => $franchise) {
            $this->rated($viewer, 5 + $index, franchise: $franchise);
            $this->rated($twin, 5 + $index, franchise: $franchise);
        }
        DB::table('feed_events')->delete();

        $this->at('2026-12-10 09:00', fn () => $this->reviewed($stranger, 'Qualquer'));
        $this->at('2026-12-10 08:00', fn () => $this->reviewed($twin, 'Parecida comigo'));
        $hit = $this->at('2026-12-09 12:00', fn () => $this->reviewed($popular, 'Todo mundo leu'));
        foreach (range(1, 6) as $index) {
            $hit->currentReview->interactions()->create(['user_id' => $this->user()->id, 'kind' => 'like']);
        }
        $this->at('2026-12-09 20:00', fn () => $this->rated($friend, 8));

        $cards = $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/feed?tab=for_you')->assertOk()->json('data');

        $this->assertSame([$friend->id, $popular->id, $twin->id, $stranger->id], collect($cards)->pluck('user.id')->all());
        $this->assertSame(['following', 'trending', 'taste', 'community'], collect($cards)->pluck('reason')->all());
    }

    public function test_one_person_and_one_title_do_not_fill_the_page(): void
    {
        $viewer = $this->user();
        $ana = $this->user();
        $viewer->following()->attach($ana->id);
        foreach (range(0, 3) as $index) {
            $this->at(Carbon::parse('2026-12-10 11:00')->subHours(7 * $index), fn () => $this->rated($ana, 8));
        }
        $same = Franchise::factory()->create();
        [$bia, $caio] = [$this->user(), $this->user()];
        $this->at('2026-12-09 10:00', fn () => $this->reviewed($bia, 'Sobre o mesmo', franchise: $same));
        $this->at('2026-12-09 09:00', fn () => $this->reviewed($caio, 'Sobre o mesmo também', franchise: $same));

        $order = collect($this->actingAs($viewer, 'sanctum')->getJson('/api/v1/feed?tab=for_you')->json('data'))->pluck('user.id')->all();

        // Ana tem mais pontos, mas só 2 cartões antes dos outros; o segundo cartão do mesmo anime vem depois.
        $this->assertSame([$ana->id, $ana->id, $bia->id], array_slice($order, 0, 3));
        $this->assertSame($caio->id, end($order));
        $this->assertCount(6, $order);
    }

    public function test_paging_keeps_the_first_order_and_rechecks_privacy(): void
    {
        $viewer = $this->user();
        $entries = collect(range(0, 44))->map(fn (int $index) => $this->at(Carbon::parse('2026-12-10 11:00')->subHours($index), fn () => $this->reviewed($this->user(), "Resenha {$index}")));

        $first = $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/feed?tab=for_you')->assertOk();
        $this->assertCount(20, $first->json('data'));
        // Depois da primeira página: algo novo chega e uma entrada vira privada.
        $this->reviewed($this->user(), 'Chegou agora');
        $hidden = $entries[30];
        $hidden->update(['visibility' => 'private']);

        $seen = collect($first->json('data'))->pluck('items.0.entry.id')->all();
        $cursor = $first->json('meta.next_cursor');
        while ($cursor) {
            $page = $this->getJson('/api/v1/feed?tab=for_you&cursor='.$cursor)->assertOk();
            $seen = [...$seen, ...collect($page->json('data'))->pluck('items.0.entry.id')->all()];
            $cursor = $page->json('meta.next_cursor');
        }

        $this->assertCount(44, $seen);
        $this->assertSame($seen, array_values(array_unique($seen)));
        $this->assertNotContains($hidden->id, $seen);
        $this->getJson('/api/v1/feed?tab=for_you&cursor=xyz')->assertUnprocessable()->assertJsonValidationErrors('cursor');
        Cache::flush();
        $this->getJson('/api/v1/feed?tab=for_you&cursor='.$first->json('meta.next_cursor'))->assertUnprocessable()->assertJsonValidationErrors('cursor');
    }

    private function reviewed(User $user, string $text, string $entryVisibility = 'public', string $reviewVisibility = 'public', ?Franchise $franchise = null): FranchiseList
    {
        $list = FranchiseList::factory()->create(array_filter(['user_id' => $user->id, 'visibility' => $entryVisibility, 'is_public' => $entryVisibility === 'public', 'franchise_id' => $franchise?->id]));
        $list->reviews()->create(['review' => $text, 'visibility' => $reviewVisibility]);

        return $list->fresh();
    }

    private function rated(User $user, float $score, ?Franchise $franchise = null): FranchiseList
    {
        return FranchiseList::factory()->create(array_filter(['user_id' => $user->id, 'score' => $score, 'visibility' => 'public', 'is_public' => true, 'franchise_id' => $franchise?->id]));
    }

    private function at(string|Carbon $time, callable $action): mixed
    {
        $previous = Carbon::now();
        Carbon::setTestNow($time);
        try {
            return $action();
        } finally {
            Carbon::setTestNow($previous);
        }
    }

    private function user(string $visibility = 'public'): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'visibility' => $visibility]);
        $user->assignRole('user');

        return $user;
    }
}
