<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\AnimeListStatus;
use App\Models\Character;
use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\Genre;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RecapTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_status_changes_record_start_and_completion_dates(): void
    {
        $user = $this->user();
        $anime = $this->anime(12);
        $this->travelTo(Carbon::parse('2026-03-10 10:00:00'));
        $id = $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/lists', ['franchise_id' => $anime->franchise_id, 'status_id' => $this->statusId('Watching')])
            ->assertCreated()->json('data.id');
        $list = FranchiseList::find($id);
        $this->assertSame('2026-03-10', $list->started_at->toDateString());
        $this->assertNull($list->completed_at);

        $this->travelTo(Carbon::parse('2026-05-02 10:00:00'));
        $this->patchJson("/api/v1/anime/lists/{$id}", ['status_id' => $this->statusId('Completed'), 'review' => 'Muito bom.', 'expected_review_id' => null])->assertOk();
        $list->refresh();
        $this->assertSame('2026-03-10', $list->started_at->toDateString());
        $this->assertSame('2026-05-02', $list->completed_at->toDateString());
        $this->assertSame('2026-05-02', $list->seasons()->first()->completed_at->toDateString());

        $this->travelTo(Carbon::parse('2026-06-01 10:00:00'));
        $this->patchJson("/api/v1/anime/lists/{$id}", ['score' => 9])->assertOk();
        $this->assertSame('2026-05-02', $list->fresh()->completed_at->toDateString());
    }

    public function test_recap_summarises_the_year(): void
    {
        $me = $this->user();
        $action = Genre::create(['name' => 'Action', 'external_id' => 1, 'source' => 'jikan', 'slug' => 'action']);
        $drama = Genre::create(['name' => 'Drama', 'external_id' => 2, 'source' => 'jikan', 'slug' => 'drama']);
        $a = $this->anime(12, [$action, $drama]);
        $b = $this->anime(24, [$action]);
        $old = $this->anime(100, [$drama]);
        $this->complete($me, $a, '2026-02-10', 9);
        $this->complete($me, $b, '2026-02-20', 7);
        $this->complete($me, $old, '2025-12-31', 10);

        $character = Character::factory()->create();
        DB::table('character_lists')->insert(['user_id' => $me->id, 'character_id' => $character->id, 'score' => 9.5, 'visibility' => 'public', 'created_at' => '2026-04-01', 'updated_at' => '2026-04-01']);

        $friend = $this->user();
        $busy = $this->user();
        $me->following()->attach([$friend->id, $busy->id]);
        foreach (range(1, 3) as $i) {
            $this->complete($busy, $this->anime(10), '2026-07-0'.$i, 8);
        }

        $this->travelTo(Carbon::parse('2026-12-02 10:00:00'));
        $this->actingAs($me, 'sanctum')->getJson('/api/v1/me/recap/2026')->assertOk()
            ->assertJsonPath('data.completed_count', 2)
            ->assertJsonPath('data.episodes', 36)
            ->assertJsonPath('data.hours', 14)
            ->assertJsonPath('data.months.1', 2)
            ->assertJsonPath('data.top_genres.0.name', 'Action')
            ->assertJsonPath('data.top_genres.0.count', 2)
            ->assertJsonPath('data.top_animes.0.franchise_id', $a->franchise_id)
            ->assertJsonCount(2, 'data.top_animes')
            ->assertJsonPath('data.top_character.id', $character->id)
            ->assertJsonPath('data.following.count', 2)
            ->assertJsonPath('data.following.percent_above', 50);

        $this->getJson('/api/v1/me/recap/2025')->assertOk()->assertJsonPath('data.completed_count', 1)->assertJsonPath('data.top_character', null);
        $this->getJson('/api/v1/me/recap/2027')->assertNotFound();
    }

    public function test_years_list_only_those_with_something_started_or_completed(): void
    {
        $me = $this->user();
        $this->complete($me, $this->anime(12), '2024-05-02', 8);
        $this->complete($me, $this->anime(24), '2026-03-10', 9);
        $this->complete($this->user(), $this->anime(12), '2023-01-10', 7);
        $this->travelTo(Carbon::parse('2026-06-01 10:00:00'));

        $this->actingAs($me, 'sanctum')->getJson('/api/v1/me/recap/years')->assertOk()->assertExactJson(['data' => [2026, 2024]]);
        $this->actingAs($this->user(), 'sanctum')->getJson('/api/v1/me/recap/years')->assertOk()->assertExactJson(['data' => []]);
    }

    private function complete(User $user, Anime $anime, string $date, float $score): void
    {
        $this->travelTo(Carbon::parse($date.' 12:00:00'));
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/lists', [
            'franchise_id' => $anime->franchise_id, 'status_id' => $this->statusId('Completed'),
            'score' => $score, 'review' => 'Gostei.', 'visibility' => 'public',
        ])->assertCreated();
        $this->travelBack();
    }

    private function statusId(string $name): int
    {
        return AnimeListStatus::where('status', $name)->value('id');
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    /** @param list<Genre> $genres */
    private function anime(int $episodes, array $genres = []): Anime
    {
        $franchise = Franchise::factory()->create();
        $anime = Anime::factory()->create(['franchise_id' => $franchise->id, 'episodes' => $episodes, 'is_adult' => false]);
        $franchise->forceFill(['representative_anime_id' => $anime->id])->save();
        $anime->genres()->attach(collect($genres)->pluck('id'));

        return $anime;
    }
}
