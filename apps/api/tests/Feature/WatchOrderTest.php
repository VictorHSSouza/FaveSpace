<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\AnimeListStatus;
use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class WatchOrderTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
        config(['services.anime.provider' => 'jikan']);
        $this->travelTo(Carbon::parse('2026-12-03 12:00:00'));
    }

    public function test_library_sorts_by_watch_dates_with_missing_dates_last(): void
    {
        $me = $this->user();
        $late = $this->entry($me, '2025-05-01', '2025-06-01');
        $early = $this->entry($me, '2024-01-10', '2024-03-01');
        $middle = $this->entry($me, '2024-09-01', null);
        $none = $this->entry($me, null, null);
        $this->actingAs($me, 'sanctum');

        $ids = fn (string $query) => $this->getJson("/api/v1/anime/lists?{$query}")->assertOk()->json('data.*.id');

        $this->assertSame([$early->id, $middle->id, $late->id, $none->id], $ids('sort=started_at&order=asc'));
        $this->assertSame([$late->id, $middle->id, $early->id, $none->id], $ids('sort=started_at&order=desc'));
        $this->assertSame([$early->id, $late->id, $middle->id, $none->id], $ids('sort=completed_at&order=asc'));
        // Sem data, o empate segue o id na mesma direção da ordenação.
        $this->assertSame([$late->id, $early->id, $none->id, $middle->id], $ids('sort=completed_at&order=desc'));

        $this->getJson("/api/v1/anime/lists/{$early->id}")->assertOk()
            ->assertJsonPath('data.started_at', '2024-01-10')
            ->assertJsonPath('data.completed_at', '2024-03-01');
        $this->getJson('/api/v1/anime/lists/seasons?sort=completed_at&order=asc')->assertOk();
    }

    public function test_dates_sent_with_the_status_change_are_kept(): void
    {
        $me = $this->user();
        $franchise = Franchise::factory()->create();

        $id = $this->actingAs($me, 'sanctum')->postJson('/api/v1/anime/lists', [
            'franchise_id' => $franchise->id, 'status_id' => $this->statusId('Watching'), 'started_at' => '2023-02-01',
        ])->assertCreated()->assertJsonPath('data.started_at', '2023-02-01')->json('data.id');

        $this->patchJson("/api/v1/anime/lists/{$id}", [
            'status_id' => $this->statusId('Completed'), 'completed_at' => '2023-04-15',
            'review' => 'Ótimo.', 'expected_review_id' => null,
        ])->assertOk()->assertJsonPath('data.completed_at', '2023-04-15');

        $list = FranchiseList::find($id);
        $this->assertSame('2023-02-01', $list->started_at->toDateString());
        $this->assertSame('2023-04-15', $list->completed_at->toDateString());
        $this->assertSame('2023-04-15', $list->seasons()->first()->completed_at->toDateString());

        // Sem data enviada, concluir continua gravando o dia atual.
        $other = $this->postJson('/api/v1/anime/lists', [
            'franchise_id' => Franchise::factory()->create()->id, 'status_id' => $this->statusId('Completed'), 'review' => 'Bom.',
        ])->assertCreated()->json('data.id');
        $this->assertSame('2026-12-03', FranchiseList::find($other)->completed_at->toDateString());
    }

    public function test_dates_can_be_corrected_later(): void
    {
        $me = $this->user();
        $list = $this->entry($me, '2024-01-10', '2024-03-01');

        $this->actingAs($me, 'sanctum')->patchJson("/api/v1/anime/lists/{$list->id}", ['started_at' => '2023-12-25', 'completed_at' => '2024-01-05'])
            ->assertOk()
            ->assertJsonPath('data.started_at', '2023-12-25')
            ->assertJsonPath('data.completed_at', '2024-01-05');

        $this->patchJson("/api/v1/anime/lists/{$list->id}", ['started_at' => null])->assertOk()
            ->assertJsonPath('data.started_at', null)
            ->assertJsonPath('data.completed_at', '2024-01-05');
    }

    public function test_a_completion_takes_a_time_in_the_time_zone_of_the_person(): void
    {
        $me = $this->user();
        $list = $this->entry($me, '2024-01-10', '2024-03-01');
        $url = "/api/v1/anime/lists/{$list->id}";
        $this->actingAs($me, 'sanctum');
        $this->getJson($url)->assertOk()->assertJsonPath('data.completed_time', null);

        // 23:30 em Manaus já é o dia seguinte em São Paulo: o instante é o mesmo.
        $this->patchJson($url, ['completed_at' => '2026-11-30T23:30:00-04:00'])->assertOk()
            ->assertJsonPath('data.completed_at', '2026-12-01')
            ->assertJsonPath('data.completed_time', '2026-12-01T03:30:00Z');
        $this->assertSame('2026-12-01 00:30:00', $list->fresh()->completed_at->format('Y-m-d H:i:s'));
        $this->patchJson($url, ['completed_at' => '2026-12-02T01:15:00.000Z'])->assertOk()
            ->assertJsonPath('data.completed_at', '2026-12-01')
            ->assertJsonPath('data.completed_time', '2026-12-02T01:15:00Z');

        // Meia-noite informada continua sendo uma hora conhecida; só o dia apaga a hora.
        $this->patchJson($url, ['completed_at' => '2026-12-01T00:00:00-03:00'])->assertOk()
            ->assertJsonPath('data.completed_time', '2026-12-01T03:00:01Z');
        $this->patchJson($url, ['completed_at' => '2026-12-01'])->assertOk()
            ->assertJsonPath('data.completed_at', '2026-12-01')->assertJsonPath('data.completed_time', null);
    }

    public function test_a_completion_time_orders_the_same_day_and_only_the_owner_sees_it(): void
    {
        $me = $this->user();
        $first = $this->entry($me, null, '2026-12-02 09:00:00');
        $last = $this->entry($me, null, '2026-12-02 08:00:00');
        $this->actingAs($me, 'sanctum');
        $this->patchJson("/api/v1/anime/lists/{$last->id}", ['completed_at' => '2026-12-02T20:00:00-03:00'])->assertOk();
        $this->getJson('/api/v1/anime/lists?sort=completed_at&order=asc')->assertOk()
            ->assertJsonPath('data.*.id', [$first->id, $last->id])
            ->assertJsonPath('data.1.completed_time', '2026-12-02T23:00:00Z');

        FranchiseList::query()->update(['visibility' => 'public', 'is_public' => true]);
        $this->actingAs($this->user(), 'sanctum')->getJson("/api/v1/anime/lists/{$last->id}")->assertOk()
            ->assertJsonPath('data.completed_at', '2026-12-02')->assertJsonMissingPath('data.completed_time');
    }

    public function test_a_completion_on_the_start_day_is_accepted_and_the_future_is_not(): void
    {
        $me = $this->user();
        $list = $this->entry($me, '2026-12-03 11:00:00', null, 'Watching');
        $url = "/api/v1/anime/lists/{$list->id}";
        $this->actingAs($me, 'sanctum');
        $complete = ['status_id' => $this->statusId('Completed'), 'review' => 'Bom.', 'expected_review_id' => null];

        foreach (['2026-12-03T12:06:00-03:00', '2026-12-04', '2026-12-03T10:00:00', '2026-02-30', '2026-12-03T25:00:00Z', ['x']] as $invalid) {
            $this->patchJson($url, [...$complete, 'completed_at' => $invalid])
                ->assertUnprocessable()->assertJsonValidationErrors('completed_at');
        }
        // O início foi às 11h e a conclusão veio só com o dia: não é "antes do início".
        $this->patchJson($url, [...$complete, 'completed_at' => '2026-12-03'])->assertOk();
        // Relógio um pouco adiantado vale como agora.
        $this->patchJson($url, ['completed_at' => '2026-12-03T12:03:00-03:00'])->assertOk()
            ->assertJsonPath('data.completed_time', '2026-12-03T15:00:00Z');
    }

    public function test_completing_on_a_past_day_leaves_the_unknown_start_empty(): void
    {
        $this->actingAs($this->user(), 'sanctum');
        $id = $this->postJson('/api/v1/anime/lists', [
            'franchise_id' => Franchise::factory()->create()->id, 'status_id' => $this->statusId('Completed'),
            'completed_at' => '2024-03-01', 'review' => 'Bom.',
        ])->assertCreated()->assertJsonPath('data.started_at', null)->json('data.id');

        $this->patchJson("/api/v1/anime/lists/{$id}", ['completed_at' => '2024-03-01T21:40:00-03:00'])->assertOk()
            ->assertJsonPath('data.completed_time', '2024-03-02T00:40:00Z');
    }

    public function test_invalid_dates_are_rejected(): void
    {
        $me = $this->user();
        $completed = $this->entry($me, '2024-01-10', '2024-03-01');
        $watching = $this->entry($me, '2024-01-10', null, 'Watching');
        $this->actingAs($me, 'sanctum');

        $this->patchJson("/api/v1/anime/lists/{$completed->id}", ['completed_at' => '2024-01-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('completed_at');
        $this->patchJson("/api/v1/anime/lists/{$completed->id}", ['started_at' => '2027-01-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('started_at');
        $this->patchJson("/api/v1/anime/lists/{$completed->id}", ['started_at' => '10/01/2024'])
            ->assertUnprocessable()->assertJsonValidationErrors('started_at');
        $this->patchJson("/api/v1/anime/lists/{$watching->id}", ['completed_at' => '2024-02-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('completed_at');
        $this->getJson('/api/v1/anime/lists?sort=finished')->assertUnprocessable();

        $this->assertSame('2024-03-01', $completed->fresh()->completed_at->toDateString());
        $this->assertSame('2024-01-10', $completed->fresh()->started_at->toDateString());
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    private function statusId(string $status): int
    {
        return AnimeListStatus::query()->where('status', $status)->value('id');
    }

    private function entry(User $user, ?string $started, ?string $completed, ?string $status = null): FranchiseList
    {
        $franchise = Franchise::factory()->create();
        Anime::query()->where('franchise_id', $franchise->id)->update(['episodes' => 12]);
        $list = FranchiseList::factory()->create([
            'user_id' => $user->id, 'franchise_id' => $franchise->id, 'visibility' => 'public',
            'status_id' => $this->statusId($status ?? ($completed ? 'Completed' : 'Watching')),
        ]);
        $list->forceFill(['started_at' => $started, 'completed_at' => $completed])->saveQuietly();

        return $list;
    }
}
