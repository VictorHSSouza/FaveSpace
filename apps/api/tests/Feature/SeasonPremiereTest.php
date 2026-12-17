<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\AnimeListStatus;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeasonPremiereTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    public function test_a_season_that_has_not_premiered_can_only_be_planned(): void
    {
        [$user, $listId, $seasons] = $this->entry(['FINISHED', now()->subYear()], ['NOT_YET_RELEASED', now()->addMonth()]);
        $upcoming = $seasons[1];
        $status = fn (string $name) => AnimeListStatus::where('status', $name)->value('id');
        $patch = fn (array $body) => $this->actingAs($user, 'sanctum')->patchJson("/api/v1/anime/lists/{$listId}/seasons/{$upcoming}", $body);

        $patch(['score' => 9])->assertStatus(422)->assertJsonValidationErrors(['score']);
        $patch(['review' => 'Vai ser incrível', 'expected_review_id' => null])->assertStatus(422)->assertJsonValidationErrors(['review']);
        $patch(['progress' => 3])->assertStatus(422)->assertJsonValidationErrors(['progress']);
        $patch(['status_id' => $status('Watching')])->assertStatus(422)->assertJsonValidationErrors(['status_id']);
        $patch(['status_id' => $status('Completed')])->assertStatus(422)->assertJsonValidationErrors(['status_id']);
        $patch(['tier_mode' => 'manual', 'tier_id' => 1])->assertStatus(422)->assertJsonValidationErrors(['tier_id', 'tier_mode']);
        $patch(['status_id' => $status('Plan to Watch')])->assertOk()->assertJsonPath('data.status.status', 'Plan to Watch');
        $patch(['status_id' => null])->assertOk();

        // A temporada que já estreou continua aceitando nota.
        $this->actingAs($user, 'sanctum')->patchJson("/api/v1/anime/lists/{$listId}/seasons/{$seasons[0]}", ['score' => 8])->assertOk();
    }

    public function test_people_with_the_anime_hear_once_about_a_premiere_a_week_away(): void
    {
        [$user, $listId, , $animes] = $this->entry(
            ['FINISHED', now()->subYear()],
            ['NOT_YET_RELEASED', now()->addDays(3), 'day'],
            ['NOT_YET_RELEASED', now()->addDays(5)->startOfYear()->addYear(), 'year'],
            ['NOT_YET_RELEASED', now()->addDays(20), 'day'],
        );
        $premiere = Anime::findOrFail($animes[1]);

        // Quem desistiu do anime não é avisado.
        $dropped = User::factory()->create();
        $dropped->assignRole('user');
        $this->actingAs($dropped, 'sanctum')->postJson('/api/v1/anime/lists', [
            'franchise_id' => $premiere->franchise_id, 'status_id' => AnimeListStatus::where('status', 'Dropped')->value('id'),
        ])->assertCreated();

        $this->artisan('anime:notify-premieres --dry-run')->expectsOutputToContain('1 aviso(s) seriam enviados')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 0);
        $this->artisan('anime:notify-premieres')->expectsOutputToContain('1 aviso(s) de estreia enviados')->assertSuccessful();
        $this->artisan('anime:notify-premieres')->expectsOutputToContain('0 aviso(s) de estreia enviados')->assertSuccessful();

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.kind', 'season_premiere')
            ->assertJsonPath('data.0.actor', null)
            ->assertJsonPath('data.0.anime.id', $premiere->id)
            ->assertJsonPath('data.0.anime.start_date', now()->addDays(3)->toDateString())
            ->assertJsonPath('data.0.target', ['type' => 'entry', 'id' => $listId, 'owner_id' => $user->id, 'franchise_id' => $premiere->franchise_id]);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.unread', 1);
        $this->actingAs($dropped, 'sanctum')->getJson('/api/v1/notifications')->assertJsonPath('total', 0);
    }

    public function test_a_date_without_known_precision_counts_only_off_the_first_of_the_month(): void
    {
        $first = now()->addMonthNoOverflow()->startOfMonth();
        $this->travelTo($first->copy()->subDays(2));
        $this->entry(['FINISHED', now()->subYear()], ['NOT_YET_RELEASED', $first, null]);
        $this->artisan('anime:notify-premieres')->expectsOutputToContain('0 aviso(s)')->assertSuccessful();

        $this->travelTo($first->copy()->addDays(12));
        $this->entry(['FINISHED', now()->subYear()], ['NOT_YET_RELEASED', $first->copy()->addDays(14), null]);
        $this->artisan('anime:notify-premieres')->expectsOutputToContain('1 aviso(s)')->assertSuccessful();
    }

    /**
     * Uma entrada de biblioteca (sem status) numa franquia com as temporadas dadas como
     * [status do catálogo, estreia, precisão].
     *
     * @return array{0: User, 1: int, 2: list<int>, 3: list<int>}
     */
    private function entry(array ...$parts): array
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $first = null;
        $animes = [];
        foreach ($parts as $part) {
            $anime = Anime::factory()->create([
                'status' => $part[0], 'start_date' => $part[1]->toDateString(), 'start_date_precision' => array_key_exists(2, $part) ? $part[2] : 'day',
                ...($first ? ['franchise_id' => $first->franchise_id] : []),
            ]);
            $first ??= $anime->fresh();
            $animes[] = $anime->id;
        }
        $created = $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/lists', ['franchise_id' => $first->franchise_id])->assertCreated();
        $seasonOf = collect($created->json('data.seasons'))->pluck('id', 'anime_id');

        return [$user, $created->json('data.id'), array_map(fn (int $id) => $seasonOf[$id], $animes), $animes];
    }
}
