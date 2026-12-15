<?php

namespace Tests\Feature\Feed;

use App\Models\Anime;
use App\Models\Challenge;
use App\Models\Character;
use App\Models\FeedEvent;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FeedFollowingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_editing_an_old_entry_does_not_bring_it_back_to_the_top(): void
    {
        $viewer = $this->user();
        [$ana, $bia] = [$this->followed($viewer), $this->followed($viewer)];
        $old = $this->at('2026-12-01 10:00', fn () => $this->rated($ana, 7));
        $this->at('2026-12-05 10:00', fn () => $this->rated($bia, 9));

        $this->at('2026-12-06 10:00', fn () => $old->update(['progress' => 12, 'visibility' => 'public']));

        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/feed?tab=following')->assertOk()
            ->assertJsonPath('data.0.user.id', $bia->id)
            ->assertJsonPath('data.1.user.id', $ana->id)
            ->assertJsonPath('data.1.items.0.entry.id', $old->id)
            ->assertJsonPath('data.1.items.0.kinds', ['scored'])
            ->assertJsonPath('meta.next_cursor', null);
    }

    public function test_updates_close_in_time_join_one_card_and_the_same_item_joins_one_item(): void
    {
        $viewer = $this->user();
        $ana = $this->followed($viewer);
        $first = $this->at('2026-12-01 08:00', fn () => $this->rated($ana, 6));
        $this->at('2026-12-01 09:00', fn () => $first->update(['score' => 8]));
        $this->at('2026-12-01 10:00', fn () => $first->reviews()->create(['review' => 'Melhorou muito', 'visibility' => 'public']));
        $this->at('2026-12-01 11:00', fn () => $this->rated($ana, 9));
        $this->at('2026-12-01 13:30', fn () => $this->rated($ana, 5));
        // Mais de 6 horas depois do mais recente (13:30 → 06:00 do dia anterior): outro cartão.
        $this->at('2026-11-30 06:00', fn () => $this->rated($ana, 4));

        $cards = $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/feed?tab=following')->assertOk()->json('data');

        $this->assertCount(2, $cards);
        $this->assertSame('group', $cards[0]['type']);
        $this->assertSame(3, $cards[0]['items_total']);
        $this->assertSame(['scored', 'reviewed'], array_values(array_unique($cards[0]['kinds'])));
        $item = collect($cards[0]['items'])->firstWhere('entry.id', $first->id);
        $this->assertSame(['reviewed', 'scored'], $item['kinds']);
        $this->assertSame(8.0, (float) $item['score']);
        $this->assertSame('Melhorou muito', $item['entry']['review']);
        $this->assertSame('single', $cards[1]['type']);
    }

    public function test_paging_with_the_cursor_never_repeats_even_with_new_activity(): void
    {
        $viewer = $this->user();
        $authors = collect(range(1, 9))->map(fn () => $this->followed($viewer));
        $start = Carbon::parse('2026-12-01 00:00');
        foreach (range(0, 44) as $index) {
            // Cada evento 7 horas antes do anterior: nenhum se junta a outro.
            $this->at($start->copy()->subHours(7 * $index), fn () => $this->rated($authors[$index % 9], 7));
        }

        $seen = [];
        $cursor = null;
        $pages = 0;
        do {
            $response = $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/feed?tab=following'.($cursor ? '&cursor='.$cursor : ''))->assertOk();
            foreach ($response->json('data') as $card) {
                $seen[] = $card['items'][0]['entry']['id'];
            }
            $cursor = $response->json('meta.next_cursor');
            if ($pages === 0) {
                // Chega algo novo no meio da leitura: vai para o topo, não para a página seguinte.
                $this->at('2026-12-02 00:00', fn () => $this->rated($authors[0], 10));
                $this->assertCount(20, $response->json('data'));
            }
            $pages++;
        } while ($cursor && $pages < 10);

        $this->assertSame(3, $pages);
        $this->assertCount(45, $seen);
        $this->assertSame($seen, array_values(array_unique($seen)));
        $this->getJson('/api/v1/feed?tab=following&cursor=nao-e-cursor')->assertUnprocessable()->assertJsonValidationErrors('cursor');
        $this->getJson('/api/v1/feed?tab=popular')->assertUnprocessable();
    }

    public function test_one_person_gets_at_most_three_cards_in_a_row(): void
    {
        $viewer = $this->user();
        [$ana, $bia] = [$this->followed($viewer), $this->followed($viewer)];
        foreach (range(0, 4) as $index) {
            $this->at(Carbon::parse('2026-12-10 00:00')->subHours(7 * $index), fn () => $this->rated($ana, 7));
        }
        $this->at('2026-12-01 00:00', fn () => $this->rated($bia, 7));

        $order = collect($this->actingAs($viewer, 'sanctum')->getJson('/api/v1/feed?tab=following')->json('data'))->pluck('user.id')->all();

        $this->assertSame([$ana->id, $ana->id, $ana->id, $bia->id, $ana->id, $ana->id], $order);
    }

    public function test_only_what_the_reader_may_see_shows_up(): void
    {
        $viewer = $this->user();
        $stranger = $this->user();
        $this->rated($stranger, 9, 'public');
        $this->rated($viewer, 9, 'public');

        $friend = $this->followed($viewer);
        $visible = $this->rated($friend, 8, 'public');
        $this->rated($friend, 8, 'private');
        // "Amigos" exige que a pessoa siga de volta: a amiga segue, a outra não.
        $friend->following()->attach($viewer->id);
        $followersOnly = $this->rated($friend, 8, 'friends');
        $oneWay = $this->followed($viewer);
        $this->rated($oneWay, 8, 'friends');
        $quiet = $this->rated($friend, 8, 'public');
        $quiet->reviews()->create(['review' => 'Só para mim', 'visibility' => 'private']);
        $adult = Anime::factory()->create(['is_adult' => true]);
        $this->rated($friend, 8, 'public', $adult->franchise_id);

        $blocked = $this->followed($viewer);
        $this->rated($blocked, 8, 'public');
        DB::table('user_blocks')->insert(['blocker_id' => $viewer->id, 'blocked_id' => $blocked->id]);
        $blocker = $this->followed($viewer);
        $this->rated($blocker, 8, 'public');
        DB::table('user_blocks')->insert(['blocker_id' => $blocker->id, 'blocked_id' => $viewer->id]);
        $suspended = $this->followed($viewer);
        $this->rated($suspended, 8, 'public');
        $suspended->forceFill(['suspended_at' => now()])->save();

        $cards = $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/feed?tab=following')->assertOk()->json('data');

        $this->assertSame([$friend->id], collect($cards)->pluck('user.id')->unique()->values()->all());
        $entries = collect($cards)->flatMap(fn ($card) => $card['items'])->pluck('entry.id')->sort()->values()->all();
        $this->assertSame(collect([$visible->id, $followersOnly->id, $quiet->id])->sort()->values()->all(), $entries);
        $quietItem = collect($cards)->flatMap(fn ($card) => $card['items'])->firstWhere('entry.id', $quiet->id);
        $this->assertSame(['scored'], $quietItem['kinds']);
        $this->assertNull($quietItem['entry']['review']);
        $this->assertSame(1, FeedEvent::where(['subject_id' => $quiet->id, 'kind' => 'reviewed'])->count());
    }

    public function test_characters_and_challenges_show_up_and_a_challenge_is_its_own_card(): void
    {
        $viewer = $this->user();
        $ana = $this->followed($viewer);
        $character = Character::factory()->create();
        $challenge = Challenge::create(['title' => 'Melhor herói', 'slug' => 'melhor-heroi', 'group_size' => 1, 'max_picks' => 5, 'status' => 'active']);
        $this->at('2026-12-01 10:00', fn () => $this->actingAs($ana, 'sanctum')->postJson('/api/v1/character/lists', ['character_id' => $character->id, 'score' => 9, 'review' => 'Favorito', 'expected_review_id' => null, 'visibility' => 'public'])->assertCreated());
        $this->at('2026-12-01 10:30', fn () => $this->putJson("/api/v1/challenges/{$challenge->slug}/entry", ['picks' => [['character_ids' => [$character->id]]], 'visibility' => 'public'])->assertCreated());

        $cards = $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/feed?tab=following')->assertOk()->json('data');

        $this->assertSame(['challenge_entry', 'character_review_update'], collect($cards)->pluck('items.0.entry.type')->all());
        $this->assertSame(['reviewed', 'scored'], $cards[1]['items'][0]['kinds']);
        $this->assertSame('Favorito', $cards[1]['items'][0]['entry']['review']);
    }

    public function test_the_comment_count_skips_hidden_blocked_and_suspended_comments(): void
    {
        $viewer = $this->user();
        $ana = $this->followed($viewer);
        $list = $this->rated($ana, 8);
        $review = $list->reviews()->create(['review' => 'Bom', 'visibility' => 'public']);
        $comment = fn (User $user, array $extra = []) => tap($review->comments()->create(['user_id' => $user->id, 'body' => 'Oi', 'parent_id' => $extra['parent_id'] ?? null]),
            fn ($created) => isset($extra['hidden_at']) ? $created->forceFill(['hidden_at' => $extra['hidden_at']])->save() : null);
        $kept = $comment($this->user());
        $comment($this->user(), ['parent_id' => $kept->id]);
        $comment($this->user(), ['hidden_at' => now()]);
        $hiddenParent = $comment($this->user(), ['hidden_at' => now()]);
        $comment($this->user(), ['parent_id' => $hiddenParent->id]);
        $suspended = $this->user();
        $comment($suspended);
        $suspended->forceFill(['suspended_at' => now()])->save();
        $blocked = $this->user();
        $comment($blocked);
        DB::table('user_blocks')->insert(['blocker_id' => $viewer->id, 'blocked_id' => $blocked->id]);

        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/feed?tab=following')->assertOk()
            ->assertJsonPath('data.0.items.0.entry.review_comments_count', 2);
        $this->getJson('/api/v1/feed')->assertOk()->assertJsonPath('data.0.review_comments_count', 2);
    }

    private function rated(User $user, float $score, string $visibility = 'public', ?int $franchiseId = null): FranchiseList
    {
        return FranchiseList::factory()->create(array_filter([
            'user_id' => $user->id, 'score' => $score, 'visibility' => $visibility, 'is_public' => $visibility === 'public', 'franchise_id' => $franchiseId,
        ], fn ($value) => $value !== null));
    }

    private function at(string|Carbon $time, callable $action): mixed
    {
        Carbon::setTestNow($time);
        try {
            return $action();
        } finally {
            Carbon::setTestNow();
        }
    }

    private function followed(User $viewer): User
    {
        $user = $this->user();
        $viewer->following()->attach($user->id);

        return $user;
    }

    private function user(): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'visibility' => 'public']);
        $user->assignRole('user');

        return $user;
    }
}
