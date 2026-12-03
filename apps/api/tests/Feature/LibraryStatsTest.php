<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\AnimeListStatus;
use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\Genre;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LibraryStatsTest extends TestCase
{
    use LazilyRefreshDatabase;

    private int $genreSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_totals_histogram_and_genres_follow_the_effective_score(): void
    {
        $me = $this->user();
        $action = $this->genre('Action');
        $drama = $this->genre('Drama');
        $watching = AnimeListStatus::query()->create(['status' => 'Watching']);

        $this->entry($me, 10, [$action]);
        $this->entry($me, 8.5, [$action, $drama]);
        $this->entry($me, null, [$drama], status: $watching);
        // Sem nota manual: vale a média das temporadas (7 e 6 → 6,5).
        $bySeasons = $this->entry($me, null, [$action]);
        $this->season($bySeasons, 7);
        $this->season($bySeasons, 6);

        $response = $this->actingAs($me, 'sanctum')->getJson("/api/v1/anime/users/{$me->id}/stats")->assertOk()
            ->assertJsonPath('data.total', 4)
            ->assertJsonPath('data.scored_count', 3)
            ->assertJsonPath('data.average_score', 8.33)
            ->assertJsonPath('data.perfect_count', 1)
            ->assertJsonPath('data.top_genre', 'Action')
            ->assertJsonPath('data.genres.0.name', 'Action')
            ->assertJsonPath('data.genres.0.count', 3)
            ->assertJsonPath('data.genres.0.average_score', 8.33)
            ->assertJsonPath('data.genres.1.name', 'Drama')
            ->assertJsonPath('data.genres.1.count', 2)
            ->assertJsonPath('data.genres.1.average_score', 8.5);

        $histogram = collect($response->json('data.score_histogram'))->pluck('count', 'score');
        $this->assertCount(10, $histogram);
        $this->assertSame([6 => 1, 8 => 1, 10 => 1], $histogram->filter()->all());

        $statuses = collect($response->json('data.statuses'))->pluck('count', 'name');
        $this->assertSame(1, $statuses['Watching']);
        $this->assertSame(3, $statuses['']);
    }

    public function test_only_entries_visible_to_the_viewer_count(): void
    {
        [$me, $public, $private] = [$this->user(), $this->user(), $this->user()];
        $this->entry($public, 9);
        $this->entry($public, 1, visibility: 'private');
        $private->forceFill(['visibility' => 'private'])->save();
        $this->entry($private, 3, visibility: 'followers');
        $this->entry($private, 5, visibility: 'followers');

        $this->actingAs($me, 'sanctum');
        $this->getJson("/api/v1/anime/users/{$public->id}/stats")->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.average_score', 9);
        $this->getJson("/api/v1/anime/users/{$private->id}/stats")->assertOk()
            ->assertJsonPath('data.total', 0);

        $me->following()->attach($private->id);
        $this->getJson("/api/v1/anime/users/{$private->id}/stats")->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.average_score', 4);

        $this->actingAs($public, 'sanctum')->getJson("/api/v1/anime/users/{$public->id}/stats")->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.average_score', 5);
    }

    public function test_adult_franchises_and_hentai_genre_are_left_out(): void
    {
        $me = $this->user();
        $this->entry($me, 8, [$this->genre('Action')]);
        $this->entry($me, 5, [$this->genre('Hentai')]);
        $adult = $this->entry($me, 2);
        Anime::query()->where('franchise_id', $adult->franchise_id)->update(['is_adult' => true]);

        $this->actingAs($me, 'sanctum')->getJson("/api/v1/anime/users/{$me->id}/stats")->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.average_score', 8)
            ->assertJsonCount(1, 'data.genres')
            ->assertJsonPath('data.genres.0.name', 'Action');
    }

    public function test_empty_library_has_empty_stats(): void
    {
        $me = $this->user();

        $this->actingAs($me, 'sanctum')->getJson("/api/v1/anime/users/{$me->id}/stats")->assertOk()
            ->assertJsonPath('data.total', 0)
            ->assertJsonPath('data.average_score', null)
            ->assertJsonPath('data.top_genre', null)
            ->assertJsonPath('data.genres', [])
            ->assertJsonPath('data.statuses', [])
            ->assertJsonCount(10, 'data.score_histogram');
    }

    public function test_blocked_and_suspended_profiles_are_not_found(): void
    {
        $me = $this->user();
        $blocked = $this->user();
        $suspended = $this->user();
        $suspended->forceFill(['suspended_at' => now()])->save();
        DB::table('user_blocks')->insert(['blocker_id' => $blocked->id, 'blocked_id' => $me->id]);

        $this->actingAs($me, 'sanctum');
        $this->getJson("/api/v1/anime/users/{$blocked->id}/stats")->assertNotFound();
        $this->getJson("/api/v1/anime/users/{$suspended->id}/stats")->assertNotFound();
    }

    public function test_guests_are_rejected(): void
    {
        $owner = $this->user();

        $this->getJson("/api/v1/anime/users/{$owner->id}/stats")->assertUnauthorized();
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    private function genre(string $name): Genre
    {
        $this->genreSeq++;

        return Genre::create([
            'external_id' => 9000 + $this->genreSeq, 'mal_id' => 9000 + $this->genreSeq,
            'source' => 'jikan', 'name' => $name, 'slug' => strtolower($name),
        ]);
    }

    /**
     * @param  list<Genre>  $genres
     */
    private function entry(User $user, ?float $score, array $genres = [], string $visibility = 'public', ?AnimeListStatus $status = null): FranchiseList
    {
        $franchise = Franchise::factory()->create();
        $franchise->representative->genres()->attach(collect($genres)->pluck('id'));

        return FranchiseList::factory()->create([
            'user_id' => $user->id, 'franchise_id' => $franchise->id, 'score' => $score,
            'visibility' => $visibility, 'status_id' => $status?->id,
        ]);
    }

    private function season(FranchiseList $list, float $score): void
    {
        $anime = Anime::factory()->create(['franchise_id' => $list->franchise_id]);
        $list->seasons()->create(['anime_id' => $anime->id, 'score' => $score]);
    }
}
