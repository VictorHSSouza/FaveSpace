<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\SeasonFriendsController;
use App\Models\Anime;
use App\Models\AnimeList;
use App\Models\AnimeListStatus;
use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SeasonFriendsTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
        config(['services.anime.provider' => 'jikan']);
        $this->travelTo(Carbon::parse('2026-11-15 12:00:00'));
    }

    public function test_current_season_counts_people_i_follow_and_their_average(): void
    {
        $me = $this->user();
        [$ana, $bia, $secret, $stranger] = [$this->user(), $this->user(), $this->user(), $this->user()];
        $me->following()->attach([$ana->id, $bia->id, $secret->id]);
        $hit = $this->anime('FALL', 2026);
        $other = $this->anime('FALL', 2026);
        $old = $this->anime('SPRING', 2024);

        $this->watch($ana, $hit, 'Watching', 9);
        $this->watch($bia, $hit, 'Completed', 8);
        $this->watch($secret, $hit, 'Watching', 2, 'private');
        $this->watch($stranger, $hit, 'Watching', 1);
        $this->watch($bia, $other, 'Plan to Watch', 10);
        $this->watch($ana, $old, 'Watching', 7);

        $this->actingAs($me, 'sanctum')->getJson('/api/v1/seasons/current/friends')->assertOk()
            ->assertJsonPath('data.mode', 'season')
            ->assertJsonPath('data.season', 'FALL')
            ->assertJsonPath('data.year', 2026)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.anime.id', $hit->id)
            ->assertJsonPath('data.items.0.people_count', 2)
            ->assertJsonPath('data.items.0.average_score', 8.5)
            ->assertJsonCount(2, 'data.items.0.people');
    }

    public function test_empty_season_falls_back_to_what_people_are_watching_now(): void
    {
        $me = $this->user();
        $ana = $this->user();
        $me->following()->attach($ana->id);
        $old = $this->anime('SPRING', 2022);
        $done = $this->anime('WINTER', 2021);
        $this->watch($ana, $old, 'Watching', 7);
        $this->watch($ana, $done, 'Completed', 9);

        $this->actingAs($me, 'sanctum')->getJson('/api/v1/seasons/current/friends')->assertOk()
            ->assertJsonPath('data.mode', 'watching')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.anime.id', $old->id);

        $this->getJson('/api/v1/seasons/current/friends?season=WINTER&year=2021')->assertOk()
            ->assertJsonPath('data.mode', 'season')
            ->assertJsonPath('data.items.0.anime.id', $done->id);
    }

    public function test_seasons_without_their_own_status_or_score_inherit_the_franchise(): void
    {
        $me = $this->user();
        $ana = $this->user();
        $me->following()->attach($ana->id);
        $anime = $this->anime('FALL', 2026);
        $list = FranchiseList::factory()->create([
            'user_id' => $ana->id, 'franchise_id' => $anime->franchise_id, 'visibility' => 'public',
            'status_id' => AnimeListStatus::where('status', 'Watching')->value('id'), 'score' => 7.5,
        ]);
        AnimeList::factory()->create(['franchise_list_id' => $list->id])->forceFill(['anime_id' => $anime->id, 'status_id' => null, 'score' => null])->save();

        $this->actingAs($me, 'sanctum')->getJson('/api/v1/seasons/current/friends')->assertOk()
            ->assertJsonPath('data.mode', 'season')
            ->assertJsonPath('data.items.0.anime.id', $anime->id)
            ->assertJsonPath('data.items.0.average_score', 7.5);
    }

    public function test_season_follows_the_calendar(): void
    {
        $this->assertSame(['WINTER', 2027], SeasonFriendsController::seasonOf(Carbon::parse('2027-01-10')));
        $this->assertSame(['SPRING', 2026], SeasonFriendsController::seasonOf(Carbon::parse('2026-06-30')));
        $this->assertSame(['SUMMER', 2026], SeasonFriendsController::seasonOf(Carbon::parse('2026-07-01')));
        $this->assertSame(['FALL', 2026], SeasonFriendsController::seasonOf(Carbon::parse('2026-12-31')));
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    private function anime(string $season, int $year): Anime
    {
        return Anime::factory()->create(['franchise_id' => Franchise::factory()->create()->id, 'season' => $season, 'season_year' => $year]);
    }

    private function watch(User $user, Anime $anime, string $status, float $score, string $visibility = 'public'): void
    {
        $list = FranchiseList::factory()->create(['user_id' => $user->id, 'franchise_id' => $anime->franchise_id, 'visibility' => $visibility]);
        AnimeList::factory()->create(['franchise_list_id' => $list->id])
            ->forceFill(['anime_id' => $anime->id, 'status_id' => AnimeListStatus::where('status', $status)->value('id'), 'score' => $score])
            ->save();
    }
}
