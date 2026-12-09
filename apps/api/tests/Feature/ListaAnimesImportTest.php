<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\AnimeList;
use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\FranchiseListReview;
use App\Models\SocialNotification;
use App\Models\User;
use Database\Seeders\AnimeListStatusSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ListaAnimesImportTest extends TestCase
{
    use LazilyRefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeListStatusSeeder::class);
        config(['services.anime.provider' => 'jikan']);
        $this->travelTo(Carbon::parse('2026-12-04 12:00:00'));
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'listaanimes-import-'.uniqid();
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_imports_review_versions_score_history_and_original_dates_without_social_effects(): void
    {
        $me = $this->user();
        $franchise = Franchise::factory()->create();
        $series = Anime::query()->where('franchise_id', $franchise->id)->firstOrFail();
        $movie = Anime::factory()->create(['franchise_id' => $franchise->id, 'type' => 'MOVIE']);

        $this->import($me, [$this->entry(1, $series, [
            'completed_at' => '2025-04-16T19:00:00-03:00',
            'score' => 7.5,
            'events' => [
                ['at' => '2025-04-16T19:00:00-03:00', 'score' => 8, 'text' => 'Primeira impressão'],
                ['at' => '2025-04-16T19:15:00-03:00', 'score' => 8, 'text' => 'Primeira impressão, revista'],
                ['at' => '2025-06-01T10:00:00-03:00', 'score' => 7.5, 'text' => null],
            ],
            'extra_entries' => [['nome' => 'Filme', 'status' => 'Completed', 'completed_at' => '2025-07-14T19:00:00-03:00', 'score' => 10, 'review' => 'Obra prima']],
        ], $movie)])->assertSuccessful();

        $list = FranchiseList::query()->where('user_id', $me->id)->sole();
        $this->actingAs($me, 'sanctum');
        $this->getJson("/api/v1/anime/lists/{$list->id}")->assertOk()
            ->assertJsonPath('data.status.status', 'Completed')
            ->assertJsonPath('data.started_at', null)
            ->assertJsonPath('data.completed_at', '2025-04-16')
            ->assertJsonPath('data.score', 7.5)
            ->assertJsonPath('data.visibility', 'followers');

        $reviews = $this->getJson("/api/v1/anime/lists/{$list->id}/history/reviews")->assertOk()->json('data');
        $this->assertSame(['Primeira impressão, revista', 'Primeira impressão'], array_column($reviews, 'review'));
        $this->assertSame([2, 1], array_column($reviews, 'version_number'));
        $this->assertSame('2025-04-16 22:15:00', Carbon::parse($reviews[0]['created_at'])->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(['followers'], array_values(array_unique(array_column($reviews, 'visibility'))));

        // A nota repetida não entra de novo; a mudança só de nota entra com a própria data.
        $scores = $this->getJson("/api/v1/anime/lists/{$list->id}/history/scores")->assertOk()->json('data');
        $this->assertEquals([7.5, 8], array_column($scores, 'score'));
        $this->assertSame('2025-06-01 13:00:00', Carbon::parse($scores[0]['created_at'])->utc()->format('Y-m-d H:i:s'));

        $seasons = AnimeList::query()->where('franchise_list_id', $list->id)->get()->keyBy('anime_id');
        $this->assertSame('2025-04-16 22:00:00', $seasons[$series->id]->completed_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2025-07-14 22:00:00', $seasons[$movie->id]->completed_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(10.0, $seasons[$movie->id]->score);
        $this->assertSame('Obra prima', $seasons[$movie->id]->currentReview->review);
        $this->assertSame('2025-07-14 22:00:00', $seasons[$movie->id]->review_updated_at->utc()->format('Y-m-d H:i:s'));

        // A franquia fica com a data da última atividade, não com a da importação.
        $this->assertSame('2025-07-14 22:00:00', $list->updated_at->utc()->format('Y-m-d H:i:s'));
        // Entram no tier automático pela nota: 7,5 no B e 10 no S.
        $this->assertSame('B', $list->fresh()->tier?->name);
        $this->assertSame('S', $seasons[$movie->id]->fresh()->tier?->name);
        $this->assertNull($seasons[$series->id]->fresh()->tier_id);
        $this->assertSame(0, SocialNotification::query()->count());
    }

    public function test_completed_entry_leaves_seasons_released_later_without_status(): void
    {
        $me = $this->user();
        $franchise = Franchise::factory()->create();
        $series = Anime::query()->where('franchise_id', $franchise->id)->firstOrFail();
        $series->update(['status' => 'FINISHED', 'start_date' => '2023-09-29']);
        $sequel = Anime::factory()->create(['franchise_id' => $franchise->id, 'status' => 'FINISHED', 'start_date' => '2026-01-16']);
        $announced = Anime::factory()->create(['franchise_id' => $franchise->id, 'status' => 'NOT_YET_RELEASED', 'start_date' => null]);

        $this->import($me, [$this->entry(1, $series, ['completed_at' => '2025-05-26T01:51:00-03:00'])])->assertSuccessful();

        $seasons = AnimeList::query()->where('franchise_list_id', FranchiseList::query()->where('user_id', $me->id)->sole()->id)->get()->keyBy('anime_id');
        $this->assertSame('Completed', $seasons[$series->id]->status?->status);
        $this->assertSame([null, null], [$seasons[$sequel->id]->status_id, $seasons[$sequel->id]->completed_at]);
        $this->assertSame([null, null], [$seasons[$announced->id]->status_id, $seasons[$announced->id]->completed_at]);
    }

    public function test_paused_entry_keeps_its_start_date_and_progress_without_completion(): void
    {
        $me = $this->user();
        $anime = Anime::query()->where('franchise_id', Franchise::factory()->create()->id)->firstOrFail();

        $this->import($me, [$this->entry(42, $anime, [
            'status' => 'On Hold', 'started_at' => '2025-08-17T03:51:00-03:00', 'completed_at' => null, 'progress' => 31, 'score' => 6,
            'events' => [['at' => '2025-08-17T03:51:00-03:00', 'score' => 6, 'text' => 'Hora da pausa']],
        ])])->assertSuccessful();

        $list = FranchiseList::query()->where('user_id', $me->id)->sole();
        $this->assertSame('2025-08-17 06:51:00', $list->started_at->utc()->format('Y-m-d H:i:s'));
        $this->assertNull($list->completed_at);
        $season = AnimeList::query()->where('franchise_list_id', $list->id)->where('anime_id', $anime->id)->sole();
        $this->assertSame([31, 'On Hold', null], [$season->progress, $season->status->status, $season->completed_at]);
    }

    public function test_dry_run_writes_nothing_and_existing_franchises_are_skipped(): void
    {
        $me = $this->user();
        $kept = Anime::query()->where('franchise_id', Franchise::factory()->create()->id)->firstOrFail();
        $new = Anime::query()->where('franchise_id', Franchise::factory()->create()->id)->firstOrFail();
        $existing = FranchiseList::factory()->create(['user_id' => $me->id, 'franchise_id' => $kept->franchise_id, 'score' => 3]);
        $entries = [$this->entry(1, $kept), $this->entry(2, $new)];

        $this->import($me, $entries, ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(1, FranchiseList::query()->where('user_id', $me->id)->count());

        $this->import($me, $entries)->assertSuccessful()->expectsOutputToContain('Pulada #1');
        $this->import($me, $entries)->assertSuccessful();

        $this->assertSame(2, FranchiseList::query()->where('user_id', $me->id)->count());
        $this->assertSame(1, FranchiseListReview::query()->count());
        $this->assertSame(3.0, $existing->fresh()->score);
    }

    public function test_rejects_inconsistent_files_without_writing(): void
    {
        $me = $this->user();
        $anime = Anime::query()->where('franchise_id', Franchise::factory()->create()->id)->firstOrFail();
        $other = Anime::query()->where('franchise_id', Franchise::factory()->create()->id)->firstOrFail();
        $valid = $this->entry(1, $anime);

        $cases = [
            'sem resenha' => [array_merge($valid, ['events' => [['at' => '2025-01-01T10:00:00-03:00', 'score' => 7, 'text' => null]]])],
            'conclusão antes do início' => [array_merge($valid, ['started_at' => '2025-02-01T10:00:00-03:00'])],
            'nota inválida' => [array_merge($valid, ['score' => 7.25])],
            'extra de outra franquia' => [$this->entry(1, $anime, ['extra_entries' => [['nome' => 'X', 'status' => 'Completed', 'completed_at' => '2025-01-02T10:00:00-03:00']]], $other)],
            'franquia repetida' => [$valid, $this->entry(2, $anime)],
        ];
        foreach ($cases as $entries) {
            $this->import($me, $entries)->assertFailed();
        }
        $this->import($me, [$valid], matches: ['entries' => [['ordem' => 1, 'anime_id' => null, 'extra_entries' => []]]])->assertFailed();

        $this->assertSame(0, FranchiseList::query()->count());
    }

    private function user(): User
    {
        $user = User::factory()->create(['visibility' => 'private', 'default_visibility' => 'followers']);
        $user->assignRole('user');

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function entry(int $ordem, Anime $anime, array $overrides = [], ?Anime $extra = null): array
    {
        return array_merge([
            'ordem' => $ordem, 'nome' => "Anime {$ordem}", 'mal_id' => null, 'status' => 'Completed',
            'started_at' => null, 'completed_at' => '2025-01-01T10:00:00-03:00', 'progress' => null, 'score' => 7,
            'events' => [['at' => '2025-01-01T10:00:00-03:00', 'score' => 7, 'text' => 'Bom']],
            'extra_entries' => [],
        ], $overrides, ['_anime' => $anime, '_extra' => $extra]);
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @param  array<string, mixed>  $options
     * @param  array<string, mixed>|null  $matches
     */
    private function import(User $user, array $entries, array $options = [], ?array $matches = null): mixed
    {
        // O id do provedor vale mais que o anime_id, que é do banco onde as correspondências foram geradas.
        $matches ??= ['entries' => array_map(fn (array $entry): array => [
            'ordem' => $entry['ordem'], 'anime_id' => 999999, 'source' => $entry['_anime']->source, 'external_id' => $entry['_anime']->external_id,
            'extra_entries' => array_map(fn (int $index): array => ['index' => $index, 'anime_id' => $entry['_extra']?->id], array_keys($entry['extra_entries'])),
        ], $entries)];
        $file = $this->dir.DIRECTORY_SEPARATOR.'importacao.json';
        $matchFile = $this->dir.DIRECTORY_SEPARATOR.'correspondencias.json';
        File::put($file, json_encode(['timezone' => 'America/Sao_Paulo', 'entries' => array_map(
            fn (array $entry): array => array_diff_key($entry, ['_anime' => true, '_extra' => true]), $entries,
        )]));
        File::put($matchFile, json_encode($matches));

        return $this->artisan('listaanimes:import', ['user' => $user->id, 'file' => $file, 'matches' => $matchFile] + $options);
    }
}
