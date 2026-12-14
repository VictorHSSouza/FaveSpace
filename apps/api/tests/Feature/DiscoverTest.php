<?php

namespace Tests\Feature;

use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\Genre;
use App\Models\User;
use App\Services\Recommendations;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DiscoverTest extends TestCase
{
    use LazilyRefreshDatabase;

    private Genre $action;

    private Genre $romance;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->action = Genre::create(['name' => 'Action', 'external_id' => 1, 'slug' => 'action', 'source' => config('services.anime.provider')]);
        $this->romance = Genre::create(['name' => 'Romance', 'external_id' => 2, 'slug' => 'romance', 'source' => config('services.anime.provider')]);
    }

    public function test_for_you_follows_the_taste_and_skips_owned_dismissed_and_adult(): void
    {
        $me = $this->user();
        $liked = $this->franchise('Liked', $this->action, 100);
        $this->entry($me, $liked, 9);
        $action = $this->franchise('More action', $this->action, 50);
        $romance = $this->franchise('Popular romance', $this->romance, 60);
        $dismissed = $this->franchise('Dismissed', $this->action, 90);
        $adult = $this->franchise('Adult', $this->action, 95, adult: true);

        $this->actingAs($me, 'sanctum')->putJson("/api/v1/me/discover/dismissals/{$dismissed->id}")->assertNoContent();
        $sections = collect($this->getJson('/api/v1/me/discover')->assertOk()->json('data.sections'))->keyBy('key');

        $forYou = array_column(array_column($sections['for_you']['items'], 'franchise'), 'id');
        $this->assertSame([$action->id, $romance->id], $forYou);
        $this->assertSame(['type' => 'genre', 'genre' => 'Action'], $sections['for_you']['items'][0]['reason']);
        $all = collect($sections)->flatMap(fn ($section) => array_column(array_column($section['items'], 'franchise'), 'id'));
        $this->assertNotContains($liked->id, $all);
        $this->assertNotContains($dismissed->id, $all);
        $this->assertNotContains($adult->id, $all);

        $this->deleteJson("/api/v1/me/discover/dismissals/{$dismissed->id}")->assertNoContent();
        $this->assertContains($dismissed->id, collect($this->getJson('/api/v1/me/discover')->json('data.sections'))
            ->flatMap(fn ($section) => array_column(array_column($section['items'], 'franchise'), 'id')));
    }

    public function test_followed_people_count_only_what_the_viewer_can_see(): void
    {
        $me = $this->user();
        $open = $this->user();
        $hidden = $this->user();
        $me->following()->attach([$open->id, $hidden->id]);
        $seen = $this->franchise('Seen', $this->romance, 1);
        $secret = $this->franchise('Secret', $this->romance, 2);
        $this->entry($open, $seen, 8);
        $this->entry($hidden, $secret, 8, 'private');

        $items = collect($this->actingAs($me, 'sanctum')->getJson('/api/v1/me/discover')->json('data.sections'))
            ->firstWhere('key', 'for_you')['items'];
        $reasons = collect($items)->mapWithKeys(fn ($item) => [$item['franchise']['id'] => $item['reason']]);

        $this->assertSame(['type' => 'followed', 'count' => 1], $reasons[$seen->id]);
        $this->assertSame(['type' => 'popular'], $reasons[$secret->id]);
    }

    public function test_trending_counts_only_public_entries_and_season_uses_the_current_season(): void
    {
        Carbon::setTestNow('2026-12-14');
        $me = $this->user();
        $public = $this->franchise('Public pick', $this->action, 1);
        $private = $this->franchise('Private pick', $this->romance, 1);
        $seasonal = $this->franchise('This season', $this->romance, 5, season: ['FALL', 2026]);
        foreach (range(1, 2) as $i) {
            $this->entry($this->user(), $public, 8);
            $this->entry($this->user(), $private, 8, 'private');
        }

        $sections = collect($this->actingAs($me, 'sanctum')->getJson('/api/v1/me/discover')->json('data.sections'))->keyBy('key');

        $this->assertSame([$seasonal->id], array_column(array_column($sections['season']['items'], 'franchise'), 'id'));
        $this->assertSame([$public->id], array_column(array_column($sections['trending']['items'], 'franchise'), 'id'));
        $this->assertSame(['type' => 'trending', 'count' => 2], $sections['trending']['items'][0]['reason']);
        $this->assertSame(['WINTER', 2027], Recommendations::currentSeason(Carbon::parse('2027-02-01')));
        Carbon::setTestNow();
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    private function franchise(string $title, Genre $genre, int $popularity, bool $adult = false, ?array $season = null): Franchise
    {
        $franchise = Franchise::factory()->create(['title' => $title, 'source' => config('services.anime.provider')]);
        $anime = $franchise->animes()->first();
        $anime->forceFill(['popularity' => $popularity, 'is_adult' => $adult, 'season' => $season[0] ?? null, 'season_year' => $season[1] ?? null])->save();
        $anime->genres()->attach($genre->id);
        Franchise::refreshListed([$franchise->id]);

        return $franchise;
    }

    private function entry(User $user, Franchise $franchise, float $score, string $visibility = 'public'): FranchiseList
    {
        return FranchiseList::create(['user_id' => $user->id, 'franchise_id' => $franchise->id, 'score' => $score, 'visibility' => $visibility]);
    }
}
