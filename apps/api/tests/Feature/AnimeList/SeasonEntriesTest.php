<?php

namespace Tests\Feature\AnimeList;

use App\Models\Anime;
use App\Models\AnimeListStatus;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SeasonEntriesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_show_lists_seasons_by_premiere_and_a_season_takes_a_completion_date(): void
    {
        $owner = $this->user();
        $series = Anime::factory()->create(['type' => 'TV', 'start_date' => '2017-10-03']);
        $special = Anime::factory()->create(['type' => 'SPECIAL', 'start_date' => '2016-12-18', 'franchise_id' => $series->franchise_id]);
        $unknown = Anime::factory()->create(['type' => null, 'start_date' => null, 'franchise_id' => $series->franchise_id]);
        $movie = Anime::factory()->create(['type' => 'MOVIE', 'start_date' => '2023-06-16', 'franchise_id' => $series->franchise_id]);
        $listId = $this->actingAs($owner, 'sanctum')->postJson('/api/v1/anime/lists', ['franchise_id' => $series->franchise_id, 'visibility' => 'public'])
            ->assertCreated()->json('data.id');

        $seasons = $this->getJson("/api/v1/anime/lists/{$listId}")->assertOk()->json('data.seasons');
        $this->assertSame([$special->id, $series->id, $movie->id, $unknown->id], array_column($seasons, 'anime_id'));
        $this->assertSame('MOVIE', $seasons[2]['anime']['type']);
        $this->assertArrayHasKey('image', $seasons[2]['anime']);
        $movieSeason = $seasons[2]['id'];
        $completed = AnimeListStatus::where('status', 'Completed')->value('id');
        $watching = AnimeListStatus::where('status', 'Watching')->value('id');

        Carbon::setTestNow('2026-12-08 15:00:00');
        $this->patchJson("/api/v1/anime/lists/{$listId}/seasons/{$movieSeason}", ['status_id' => $completed])
            ->assertOk()->assertJsonPath('data.completed_at', '2026-12-08');
        $this->patchJson("/api/v1/anime/lists/{$listId}/seasons/{$movieSeason}", ['completed_at' => '2025-11-02'])
            ->assertOk()->assertJsonPath('data.completed_at', '2025-11-02')->assertJsonPath('data.completed_time', null);
        $this->patchJson("/api/v1/anime/lists/{$listId}/seasons/{$movieSeason}", ['completed_at' => '2025-11-02T21:40:00-03:00'])
            ->assertOk()->assertJsonPath('data.completed_at', '2025-11-02')->assertJsonPath('data.completed_time', '2025-11-03T00:40:00Z');
        $this->getJson("/api/v1/anime/lists/{$listId}")->assertOk()->assertJsonPath('data.seasons.2.completed_time', '2025-11-03T00:40:00Z');
        $this->getJson('/api/v1/anime/lists/seasons?sort=completed_at&order=desc')->assertOk()
            ->assertJsonPath('data.0.completed_time', '2025-11-03T00:40:00Z');
        $this->actingAs($this->user(), 'sanctum')->getJson("/api/v1/anime/lists/{$listId}")->assertOk()
            ->assertJsonPath('data.seasons.2.completed_at', '2025-11-02')->assertJsonMissingPath('data.seasons.2.completed_time');
        $this->actingAs($owner, 'sanctum');
        $this->patchJson("/api/v1/anime/lists/{$listId}/seasons/{$movieSeason}", ['completed_at' => '2026-12-09'])
            ->assertUnprocessable()->assertJsonValidationErrors(['completed_at']);
        $this->patchJson("/api/v1/anime/lists/{$listId}/seasons/{$seasons[1]['id']}", ['status_id' => $watching, 'completed_at' => '2025-11-02'])
            ->assertUnprocessable()->assertJsonValidationErrors(['completed_at']);
        $this->patchJson("/api/v1/anime/lists/{$listId}/seasons/{$movieSeason}", ['status_id' => $watching])
            ->assertOk()->assertJsonPath('data.completed_at', null);
        Carbon::setTestNow();
    }

    public function test_a_new_season_review_reaches_followers_once_and_respects_visibility(): void
    {
        $owner = $this->user();
        $follower = $this->user();
        $stranger = $this->user();
        $follower->following()->attach($owner->id);
        $series = Anime::factory()->create(['type' => 'TV', 'title' => 'Clover']);
        $movie = Anime::factory()->create(['type' => 'MOVIE', 'title' => 'Clover Movie', 'franchise_id' => $series->franchise_id]);
        $listId = $this->actingAs($owner, 'sanctum')->postJson('/api/v1/anime/lists', ['franchise_id' => $series->franchise_id, 'visibility' => 'public'])
            ->assertCreated()->json('data.id');
        $seasonId = collect($this->getJson("/api/v1/anime/lists/{$listId}")->json('data.seasons'))->firstWhere('anime_id', $movie->id)['id'];
        $listUpdatedAt = FranchiseList::find($listId)->updated_at;

        Carbon::setTestNow(now()->addHour());
        $this->patchJson("/api/v1/anime/lists/{$listId}/seasons/{$seasonId}", ['score' => 9, 'review' => 'Filme ótimo', 'expected_review_id' => null])->assertOk();
        $this->assertEquals($listUpdatedAt, FranchiseList::find($listId)->updated_at);

        $feed = $this->actingAs($follower, 'sanctum')->getJson('/api/v1/feed')->assertOk()->json('data');
        $this->assertSame(['season_review_update', 'franchise_list_update'], array_column($feed, 'type'));
        $this->assertSame(['Clover Movie', 'MOVIE', 'Filme ótimo', 9], [$feed[0]['anime']['title'], $feed[0]['anime']['type'], $feed[0]['review'], $feed[0]['score']]);
        $this->assertSame([$listId, $series->franchise_id], [$feed[0]['franchise_list_id'], $feed[0]['franchise']['id']]);
        $this->postJson("/api/v1/reviews/anime/{$feed[0]['review_id']}/like")->assertOk();
        $this->assertSame(1, $this->getJson('/api/v1/feed')->json('data.0.review_likes_count'));

        // Mudar só a nota sobe a franquia, como antes, e não cria outro item de temporada.
        Carbon::setTestNow(now()->addHour());
        $this->actingAs($owner, 'sanctum')->patchJson("/api/v1/anime/lists/{$listId}/seasons/{$seasonId}", ['score' => 8])->assertOk();
        $this->assertSame(['franchise_list_update', 'season_review_update'], array_column($this->actingAs($follower, 'sanctum')->getJson('/api/v1/feed')->json('data'), 'type'));

        $this->actingAs($stranger, 'sanctum')->getJson('/api/v1/feed')->assertOk()->assertJsonCount(0, 'data');

        $current = $this->actingAs($owner, 'sanctum')->getJson("/api/v1/anime/lists/{$listId}")->json('data.seasons');
        $reviewId = collect($current)->firstWhere('id', $seasonId)['reviews'][0]['id'];
        $this->patchJson("/api/v1/anime/lists/{$listId}/seasons/{$seasonId}/reviews/{$reviewId}", ['visibility' => 'private'])->assertOk();
        $this->assertSame(['franchise_list_update'], array_column($this->actingAs($follower, 'sanctum')->getJson('/api/v1/feed')->json('data'), 'type'));
        Carbon::setTestNow();
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }
}
