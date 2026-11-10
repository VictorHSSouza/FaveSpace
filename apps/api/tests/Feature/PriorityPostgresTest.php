<?php

namespace Tests\Feature;

use App\Jobs\ImportCatalogPage;
use App\Models\Anime;
use App\Models\Franchise;
use App\Models\FranchiseList;
use App\Models\ImportRun;
use App\Models\ModerationEvent;
use App\Models\User;
use App\Notifications\ReviewActivity;
use App\Services\FranchiseService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Dotenv\Dotenv;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class PriorityPostgresTest extends TestCase
{
    public function test_prioridades_em_postgresql_isolado_com_concorrencia_e_auditoria(): void
    {
        if (getenv('FAVESPACE_TEST_POSTGRES') !== '1') {
            $this->markTestSkipped('Opt-in local PostgreSQL integration.');
        }
        $local = Dotenv::createArrayBacked(base_path())->safeLoad();
        if (($local['DB_CONNECTION'] ?? null) !== 'pgsql' || ! in_array($local['DB_HOST'] ?? '', ['127.0.0.1', 'localhost', '::1'], true)) {
            $this->markTestSkipped('Only local PostgreSQL is allowed.');
        }
        $previous = DB::getDefaultConnection();
        $schema = 'favespace_test_'.Str::lower(Str::random(12));
        $settings = array_merge(config('database.connections.pgsql'), [
            'url' => null, 'host' => $local['DB_HOST'], 'port' => $local['DB_PORT'] ?? 5432,
            'database' => $local['DB_DATABASE'], 'username' => $local['DB_USERNAME'], 'password' => $local['DB_PASSWORD'] ?? '',
            'search_path' => $schema,
        ]);
        config(['database.connections.priority_pg' => $settings, 'database.connections.priority_probe' => $settings]);
        $db = DB::connection('priority_pg');
        $db->statement('CREATE SCHEMA "'.$schema.'"');
        DB::setDefaultConnection('priority_pg');
        try {
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'priority_pg', '--force' => true, '--no-interaction' => true]), Artisan::output());
            $this->seed(RolesAndPermissionsSeeder::class);
            config(['services.anime.provider' => 'jikan']);
            $viewer = User::factory()->create();
            $viewer->assignRole('user');
            $searchable = Anime::factory()->create(['title' => 'Cowboy Bebop', 'is_adult' => false]);
            $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/anime/search?q=cowboy')
                ->assertOk()->assertJsonPath('data.0.id', $searchable->id);
            $this->getJson('/api/v1/anime/franchises/search?q=cowboy')
                ->assertOk()->assertJsonPath('data.0.id', $searchable->franchise_id);
            $first = Franchise::factory()->create();
            $second = Franchise::factory()->create();
            $favorite = $second->catalogFavorites()->create(['user_id' => $viewer->id]);
            DB::table('anime_relations')->insert(['anime_id' => $first->representative_anime_id, 'related_anime_id' => $second->representative_anime_id, 'relation_type' => 'SEQUEL']);
            $db->beginTransaction();
            app(FranchiseService::class)->rebuild('jikan');
            $probe = DB::connection('priority_probe');
            $probe->statement("SET lock_timeout = '100ms'");
            DB::setDefaultConnection('priority_probe');
            Exceptions::fake([QueryException::class]);
            $this->actingAs($viewer, 'sanctum')->postJson("/api/v1/anime/franchises/{$first->id}/favorite")->assertServerError();
            Exceptions::assertReported(QueryException::class);
            DB::setDefaultConnection('priority_pg');
            $db->commit();
            $this->assertDatabaseHas('catalog_favorites', ['id' => $favorite->id, 'franchise_id' => $first->id]);
            $this->postJson("/api/v1/anime/franchises/{$first->id}/favorite")->assertOk()->assertJsonPath('data.favorites_count', 1);

            $list = FranchiseList::factory()->public()->create(['user_id' => $viewer->id]);
            $review = $list->reviews()->create(['review' => 'Audit', 'is_public' => true]);
            $recipient = User::factory()->create();
            $recipient->assignRole('user');
            $recipient->notifyNow(new ReviewActivity('franchise', $review->id, $viewer->id, 'like'));
            $this->actingAs($recipient, 'sanctum')->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('total', 1);
            DB::table('franchise_list_reviews')->where('id', $review->id)->delete();
            $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('total', 0);
            $this->assertNull($recipient->notifications()->first()->franchise_list_review_id);

            $event = ModerationEvent::record($viewer, 'user_suspended', 'Audit', 'user', $recipient->id, ['suspended' => false], ['suspended' => true], $recipient->id);
            foreach (['update', 'delete'] as $operation) {
                try {
                    DB::transaction(function () use ($event, $operation): void {
                        $query = DB::table('moderation_events')->where('id', $event->id);
                        $operation === 'update' ? $query->update(['reason' => 'Tampered']) : $query->delete();
                    });
                    $this->fail('Audit mutation must fail.');
                } catch (QueryException $exception) {
                    $this->assertStringContainsString('immutable', $exception->getMessage());
                }
            }
            DB::table('users')->whereIn('id', [$viewer->id, $recipient->id])->delete();
            $this->assertDatabaseHas('moderation_events', ['id' => $event->id, 'actor_id' => null, 'actor_original_id' => $viewer->id, 'user_id' => null, 'user_original_id' => $recipient->id]);

            $runUser = User::factory()->create();
            $run = ImportRun::create(['user_id' => $runUser->id, 'source' => 'jikan', 'kind' => 'anime', 'parameters' => [], 'status' => 'queued']);
            try {
                DB::transaction(function () use ($run): void {
                    $run->update(['next_page' => 2]);
                    ImportCatalogPage::enqueue($run->id, 2);
                    throw new RuntimeException('Rollback cursor and job');
                });
            } catch (RuntimeException) {
                $this->assertSame(1, $run->fresh()->next_page);
                $this->assertDatabaseCount('jobs', 0);
            }
        } finally {
            while ($db->transactionLevel() > 0) {
                $db->rollBack();
            }
            DB::setDefaultConnection($previous);
            DB::purge('priority_probe');
            $db->statement('DROP SCHEMA "'.$schema.'" CASCADE');
            DB::purge('priority_pg');
        }
    }
}
