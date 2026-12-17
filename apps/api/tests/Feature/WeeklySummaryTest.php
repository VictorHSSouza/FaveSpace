<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\AnimeListStatus;
use App\Models\Franchise;
use App\Models\User;
use App\Services\PushNotifier;
use App\Services\PushPreferences;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class WeeklySummaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
        config(['services.anime.provider' => 'jikan', 'services.frontend_url' => 'https://favespace.test']);
    }

    public function test_monday_brings_last_weeks_summary_only_to_people_who_did_something(): void
    {
        [$ana, $bia, $caio] = [$this->user('Ana'), $this->user('Bia'), $this->user('Caio')];
        $this->complete($ana, $this->anime('Frieren', 28), '2026-12-09 20:00:00');
        $this->complete($ana, $this->anime('Monster', 74), '2026-12-02 20:00:00');
        $this->travelTo('2026-12-10 10:00:00');
        $this->actingAs($bia, 'sanctum')->postJson("/api/v1/users/{$ana->id}/follow")->assertSuccessful();

        $this->travelTo('2026-12-14 09:00:00');
        $this->artisan('summary:weekly')->assertSuccessful();
        $this->artisan('summary:weekly')->assertSuccessful();
        $summaries = $this->summaries($ana);
        $this->assertCount(1, $summaries, 'Um resumo por semana, mesmo rodando de novo');
        $this->assertSame(['week_start' => '2026-12-07', 'completed_count' => 1, 'episodes' => 28, 'reviews_count' => 1, 'new_followers' => 1, 'achievements' => 0],
            $summaries[0]['weekly']);
        $this->assertNull($summaries[0]['actor']);
        $this->assertSame([], $this->summaries($bia), 'Seguir alguém não conta como novidade de quem segue');
        $this->assertSame([], $this->summaries($caio));

        $week = $this->actingAs($ana, 'sanctum')->getJson('/api/v1/me/recap/week/2026-12-07')->assertOk()->json('data');
        $this->assertSame(['2026-12-07', '2026-12-13', 1, 28, 11, 1, 1], [$week['week_start'], $week['week_end'], $week['completed_count'], $week['episodes'], $week['hours'], $week['reviews_count'], $week['new_followers']]);
        $this->assertSame(['Frieren', 9.0], [$week['completed'][0]['title'], (float) $week['completed'][0]['score']]);
        $this->getJson('/api/v1/me/recap/week/2026-12-08')->assertNotFound();
        $this->getJson('/api/v1/me/recap/week/2026-12-21')->assertNotFound();
        $this->getJson('/api/v1/me/recap/week/2026-02-30')->assertNotFound();

        $this->assertNull(app(PushNotifier::class)->social($ana, $summaries[0]['id'], false), 'No aparelho, só para quem ligar');
        PushPreferences::update($ana, ['weekly_summary' => true]);
        $push = app(PushNotifier::class)->social($ana, $summaries[0]['id'], false)['payload']['notification'];
        $this->assertSame(['Seu resumo da semana chegou', 'https://favespace.test/retrospectiva/semana/2026-12-07'], [$push['title'], $push['navigate']]);
    }

    private function summaries(User $user): array
    {
        $notices = $this->actingAs($user, 'sanctum')->getJson('/api/v1/notifications')->assertOk()->json('data');

        return array_values(array_filter($notices, fn (array $item) => $item['kind'] === 'weekly_summary'));
    }

    private function complete(User $user, Anime $anime, string $when): void
    {
        $this->travelTo(Carbon::parse($when));
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/anime/lists', [
            'franchise_id' => $anime->franchise_id, 'status_id' => AnimeListStatus::where('status', 'Completed')->value('id'),
            'score' => 9, 'review' => 'Gostei.', 'visibility' => 'public',
        ])->assertCreated();
    }

    private function anime(string $title, int $episodes): Anime
    {
        $franchise = Franchise::factory()->create(['title' => $title, 'title_english' => null]);
        $anime = Anime::factory()->create(['franchise_id' => $franchise->id, 'title' => $title, 'episodes' => $episodes, 'is_adult' => false]);
        $franchise->forceFill(['representative_anime_id' => $anime->id])->save();

        return $anime;
    }

    private function user(string $name): User
    {
        return User::factory()->create(['name' => $name, 'email_verified_at' => now()])->assignRole('user');
    }
}
