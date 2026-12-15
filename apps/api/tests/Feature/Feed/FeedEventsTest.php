<?php

namespace Tests\Feature\Feed;

use App\Models\Anime;
use App\Models\AnimeListStatus;
use App\Models\Challenge;
use App\Models\Character;
use App\Models\FeedEvent;
use App\Models\FranchiseList;
use App\Models\FranchiseListReview;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FeedEventsTest extends TestCase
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

    public function test_score_completion_and_review_create_events_but_small_edits_do_not(): void
    {
        $owner = $this->user();
        $anime = Anime::factory()->create(['type' => 'TV', 'start_date' => '2020-01-01']);
        $id = $this->actingAs($owner, 'sanctum')->postJson('/api/v1/anime/lists', ['franchise_id' => $anime->franchise_id, 'visibility' => 'public'])
            ->assertCreated()->json('data.id');
        $url = "/api/v1/anime/lists/{$id}";
        $this->assertSame([], $this->events());

        // Progresso e privacidade não sobem.
        $this->patchJson($url, ['progress' => 3])->assertOk();
        $this->patchJson($url, ['visibility' => 'private'])->assertOk();
        $this->assertSame([], $this->events());

        // A primeira nota sobe; meio ponto não; 1 ponto a partir da última que subiu, sim.
        $this->patchJson($url, ['score' => 7])->assertOk();
        $this->patchJson($url, ['score' => 7.5])->assertOk();
        $this->patchJson($url, ['score' => 8])->assertOk();
        $this->assertSame([['scored', 'franchise', 7.0], ['scored', 'franchise', 8.0]], $this->events());

        $completed = AnimeListStatus::where('status', 'Completed')->value('id');
        $this->patchJson($url, ['status_id' => $completed, 'review' => 'Ótimo', 'expected_review_id' => null])->assertOk();
        $this->assertSame([['completed', 'franchise', null], ['reviewed', 'franchise', null]], array_slice($this->events(), 2));
        // Concluir a franquia marca as temporadas em massa, sem um evento por temporada.
        $this->assertSame(0, FeedEvent::where('subject_type', 'season')->count());

        // Corrigir a resenha logo depois ou a data de conclusão não sobe de novo.
        $this->patchJson($url, ['review' => 'Ótimo!', 'expected_review_id' => $this->currentReview()])->assertOk();
        $this->patchJson($url, ['started_at' => '2026-11-20', 'completed_at' => '2026-12-01'])->assertOk();
        $this->assertCount(4, $this->events());

        // Uma resenha nova depois de 24 horas sobe.
        Carbon::setTestNow('2026-12-11 13:00:00');
        $this->patchJson($url, ['review' => 'Mudei de ideia', 'expected_review_id' => $this->currentReview()])->assertOk();
        $this->assertSame(['reviewed', 'franchise', null], $this->events()[4]);
        $this->assertTrue(FeedEvent::where('user_id', $owner->id)->where('franchise_id', $anime->franchise_id)->count() === 5);

        // Apagar a entrada apaga os eventos dela.
        $this->deleteJson($url)->assertOk();
        $this->assertSame([], $this->events());
    }

    public function test_a_season_completed_on_its_own_counts_once(): void
    {
        $owner = $this->user();
        $first = Anime::factory()->create(['type' => 'TV', 'start_date' => '2020-01-01']);
        Anime::factory()->create(['type' => 'TV', 'start_date' => '2021-01-01', 'franchise_id' => $first->franchise_id]);
        $id = $this->actingAs($owner, 'sanctum')->postJson('/api/v1/anime/lists', ['franchise_id' => $first->franchise_id, 'visibility' => 'public'])
            ->assertCreated()->json('data.id');
        $season = collect($this->getJson("/api/v1/anime/lists/{$id}")->json('data.seasons'))->firstWhere('anime_id', $first->id)['id'];
        $completed = AnimeListStatus::where('status', 'Completed')->value('id');
        $watching = AnimeListStatus::where('status', 'Watching')->value('id');

        $this->patchJson("/api/v1/anime/lists/{$id}/seasons/{$season}", ['status_id' => $completed, 'score' => 9])->assertOk();
        $this->assertSame([['scored', 'season', 9.0], ['completed', 'season', null]], $this->events());
        // Desmarcar e concluir de novo é uma nova conclusão; corrigir a data, não.
        $this->patchJson("/api/v1/anime/lists/{$id}/seasons/{$season}", ['status_id' => $watching])->assertOk();
        $this->patchJson("/api/v1/anime/lists/{$id}/seasons/{$season}", ['status_id' => $completed])->assertOk();
        $this->patchJson("/api/v1/anime/lists/{$id}/seasons/{$season}", ['completed_at' => '2026-12-05'])->assertOk();
        $this->assertSame(2, FeedEvent::where(['kind' => 'completed', 'subject_type' => 'season'])->count());
        $this->assertSame($first->franchise_id, FeedEvent::where('subject_type', 'season')->value('franchise_id'));
    }

    public function test_character_scores_and_reviews_and_challenge_entries_create_events(): void
    {
        $owner = $this->user();
        $character = Character::factory()->create();
        $entry = $this->actingAs($owner, 'sanctum')->postJson('/api/v1/character/lists', ['character_id' => $character->id, 'score' => 9, 'review' => 'Favorito', 'expected_review_id' => null, 'visibility' => 'public'])
            ->assertCreated()->json('data.id');
        $this->assertSame([['scored', 'character', 9.0], ['reviewed', 'character', null]], $this->events());
        $this->assertSame([$character->id], FeedEvent::pluck('character_id')->unique()->values()->all());

        $challenge = Challenge::create(['title' => 'Melhor herói', 'slug' => 'melhor-heroi', 'group_size' => 1, 'max_picks' => 5, 'status' => 'active']);
        $vote = fn () => $this->putJson("/api/v1/challenges/{$challenge->slug}/entry", ['picks' => [['character_ids' => [$character->id]]]]);
        $vote()->assertCreated();
        $vote()->assertOk();
        $this->assertSame(1, FeedEvent::where('kind', 'challenge')->count());
        $this->deleteJson("/api/v1/challenges/{$challenge->slug}/entry")->assertOk();
        $this->assertSame(0, FeedEvent::where('kind', 'challenge')->count());

        $this->deleteJson("/api/v1/character/lists/{$entry}")->assertOk();
        $this->assertSame([], $this->events());
    }

    public function test_the_migration_fills_events_from_the_history(): void
    {
        $owner = $this->user();
        $completed = AnimeListStatus::where('status', 'Completed')->value('id');
        $list = FranchiseList::factory()->create(['user_id' => $owner->id, 'status_id' => $completed]);
        DB::table('feed_events')->delete();
        DB::table('franchise_lists')->where('id', $list->id)->update(['completed_at' => '2026-01-05 00:00:00']);
        foreach ([['7.0', '2026-01-01'], ['7.5', '2026-01-02'], ['8.0', '2026-01-03']] as [$score, $at]) {
            DB::table('franchise_list_scores')->insert(['franchise_list_id' => $list->id, 'score' => $score, 'created_at' => $at, 'updated_at' => $at]);
        }
        $reviews = [['Primeira', '2026-01-05 10:00:00', null], ['Correção', '2026-01-05 11:00:00', null], ['Escondida', '2026-01-07 10:00:00', '2026-01-08'], ['Nova', '2026-01-09 10:00:00', null]];
        foreach ($reviews as [$text, $at, $hidden]) {
            $review = $list->reviews()->create(['review' => $text, 'visibility' => 'public']);
            DB::table('franchise_list_reviews')->where('id', $review->id)->update(['created_at' => $at, 'hidden_at' => $hidden]);
        }
        DB::table('feed_events')->delete();

        $migration = require database_path('migrations/2026_12_16_100000_create_feed_events.php');
        (fn () => $this->backfill())->call($migration);

        $rows = FeedEvent::orderBy('occurred_at')->orderBy('id')->get()
            ->map(fn (FeedEvent $event) => [$event->kind, $event->score, $event->occurred_at->format('Y-m-d H:i')])->all();
        $this->assertSame([
            ['scored', 7.0, '2026-01-01 00:00'],
            ['scored', 8.0, '2026-01-03 00:00'],
            ['completed', null, '2026-01-05 00:00'],
            ['reviewed', null, '2026-01-05 10:00'],
            ['reviewed', null, '2026-01-09 10:00'],
        ], $rows);
        $this->assertSame([$owner->id], FeedEvent::pluck('user_id')->unique()->values()->all());
        $this->assertSame(0, FranchiseListReview::whereNull('hidden_at')->where('review', 'Escondida')->count());
    }

    /** @return list<array{string, string, float|null}> */
    private function events(): array
    {
        return FeedEvent::orderBy('id')->get()->map(fn (FeedEvent $event) => [$event->kind, $event->subject_type, $event->score])->all();
    }

    private function currentReview(): int
    {
        return (int) FranchiseListReview::latest('id')->value('id');
    }

    private function user(): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole('user');

        return $user;
    }
}
