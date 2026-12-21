<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\Franchise;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PremiereTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo(now()->setDate(2027, 1, 4)->startOfDay());
    }

    private function premiere(string $date, ?string $precision = 'day', int $popularity = 100, array $extra = []): Anime
    {
        return Anime::factory()->create([
            'franchise_id' => Franchise::factory()->create()->id,
            'start_date' => $date,
            'start_date_precision' => $precision,
            'popularity' => $popularity,
            ...$extra,
        ]);
    }

    private function viewer(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    public function test_week_lists_exact_dates_by_popularity_and_shows_them_by_date(): void
    {
        $later = $this->premiere('2027-01-09', popularity: 500);
        $sooner = $this->premiere('2027-01-05', popularity: 300);
        $legacy = $this->premiere('2027-01-07', null, 400);
        $this->premiere('2027-01-01', 'year', 9000);
        $this->premiere('2027-02-01', null, 9000);
        $this->premiere('2027-01-11', popularity: 9000);
        $this->premiere('2027-01-06', popularity: 9000, extra: ['is_adult' => true]);
        foreach (range(1, 3) as $index) {
            $this->premiere('2027-01-08', popularity: 400 + $index);
        }
        $this->premiere('2027-01-08', popularity: 1);

        $response = $this->actingAs($this->viewer(), 'sanctum')->getJson('/api/v1/anime/premieres')->assertOk()
            ->assertJsonPath('data.mode', 'week')
            ->assertJsonCount(5, 'data.items');

        $ids = collect($response->json('data.items'))->pluck('id');
        $this->assertSame($later->id, $ids->last());
        $this->assertNotContains($sooner->id, $ids, 'Fica de fora: só os cinco mais populares.');
        $this->assertContains($legacy->id, $ids);
        $this->assertSame(['2027-01-07', '2027-01-08', '2027-01-08', '2027-01-08', '2027-01-09'], collect($response->json('data.items'))->pluck('start_date')->all());
    }

    public function test_an_empty_week_falls_back_to_upcoming_premieres(): void
    {
        $this->premiere('2027-02-20');
        $this->premiere('2027-06-01');

        $this->actingAs($this->viewer(), 'sanctum')->getJson('/api/v1/anime/premieres')->assertOk()
            ->assertJsonPath('data.mode', 'upcoming')
            ->assertJsonPath('data.items.0.start_date', '2027-02-20')
            ->assertJsonCount(1, 'data.items');
    }

    public function test_guests_cannot_list_premieres(): void
    {
        $this->getJson('/api/v1/anime/premieres')->assertUnauthorized();
    }
}
