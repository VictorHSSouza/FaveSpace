<?php

namespace Tests\Feature;

use App\Models\FranchiseList;
use App\Models\User;
use App\Notifications\ReviewActivity;
use Database\Seeders\DatabaseSeeder;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class MigrationSafetyTest extends TestCase
{
    public function test_upgrade_preserva_lista_sem_franquia_e_recusa_rollback_destrutivo(): void
    {
        $previous = DB::getDefaultConnection();
        config(['database.connections.migration_upgrade' => array_merge(config('database.connections.sqlite'), ['database' => ':memory:', 'url' => null])]);
        DB::setDefaultConnection('migration_upgrade');
        try {
            $target = '2026_10_18_234004_create_franchise_lists_and_rework_anime_lists.php';
            $files = glob(database_path('migrations/*.php'));
            sort($files);
            foreach ($files as $file) {
                if (basename($file) === $target) {
                    break;
                }
                (require $file)->up();
            }
            $userId = DB::table('users')->insertGetId(['name' => 'Legacy', 'email' => 'legacy@example.com', 'password' => 'test-hash']);
            $animeId = DB::table('animes')->insertGetId(['external_id' => 600, 'source' => 'jikan', 'title' => 'Unassigned', 'franchise_id' => null]);
            $statusId = DB::table('anime_list_status')->insertGetId(['status' => 'Watching']);
            $listId = DB::table('anime_lists')->insertGetId(['user_id' => $userId, 'anime_id' => $animeId, 'status_id' => $statusId, 'score' => 8, 'progress' => 4, 'is_public' => false, 'favorite' => true]);
            DB::table('anime_list_reviews')->insert(['anime_list_id' => $listId, 'review' => 'Keep private', 'is_public' => false]);
            DB::table('anime_list_scores')->insert(['anime_list_id' => $listId, 'score' => 8]);
            $migration = require database_path('migrations/'.$target);
            $migration->up();
            $this->assertDatabaseHas('anime_lists', ['id' => $listId, 'anime_id' => $animeId, 'score' => 8, 'progress' => 4]);
            $this->assertDatabaseHas('anime_list_reviews', ['anime_list_id' => $listId, 'review' => 'Keep private', 'is_public' => false]);
            $this->assertDatabaseHas('anime_list_scores', ['anime_list_id' => $listId, 'score' => 8]);
            $this->assertDatabaseHas('franchise_lists', ['user_id' => $userId, 'is_public' => false, 'favorite' => true]);
            $this->assertNotNull(DB::table('animes')->where('id', $animeId)->value('franchise_id'));
            try {
                $migration->down();
                $this->fail('Unsafe rollback must be refused.');
            } catch (LogicException $exception) {
                $this->assertStringContainsString('cannot be safely reversed', $exception->getMessage());
            }
            $this->assertDatabaseCount('anime_lists', 1);
        } finally {
            DB::setDefaultConnection($previous);
            DB::purge('migration_upgrade');
        }
    }

    public function test_instalacao_postgresql_em_schema_temporario_isolado(): void
    {
        if (getenv('FAVESPACE_TEST_POSTGRES') !== '1') {
            $this->markTestSkipped('Enable FAVESPACE_TEST_POSTGRES=1 to test the local PostgreSQL in an isolated temporary schema.');
        }
        $local = Dotenv::createArrayBacked(base_path())->safeLoad();
        if (($local['DB_CONNECTION'] ?? null) !== 'pgsql' || ! in_array($local['DB_HOST'] ?? '127.0.0.1', ['127.0.0.1', 'localhost', '::1'], true)) {
            $this->markTestSkipped('This integration test only connects to a local PostgreSQL.');
        }
        $schema = 'favespace_test_'.Str::lower(Str::random(12));
        $connection = array_merge(config('database.connections.pgsql'), [
            'url' => null, 'host' => $local['DB_HOST'] ?? '127.0.0.1', 'port' => $local['DB_PORT'] ?? '5432',
            'database' => $local['DB_DATABASE'], 'username' => $local['DB_USERNAME'] ?? 'postgres', 'password' => $local['DB_PASSWORD'] ?? '',
            'search_path' => $schema,
        ]);
        config(['database.connections.pgsql_isolated' => $connection]);
        $db = DB::connection('pgsql_isolated');
        $db->statement('CREATE SCHEMA "'.$schema.'"');
        try {
            $exit = Artisan::call('migrate', ['--database' => 'pgsql_isolated', '--force' => true, '--no-interaction' => true]);
            $this->assertSame(0, $exit, Artisan::output());
            $this->assertTrue(Schema::connection('pgsql_isolated')->hasTable('review_comments'));
            $this->assertTrue(Schema::connection('pgsql_isolated')->hasColumn('anime_lists', 'franchise_list_id'));
            $this->assertTrue(Schema::connection('pgsql_isolated')->hasColumn('franchise_list_reviews', 'hidden_at'));
            $this->assertTrue(Schema::connection('pgsql_isolated')->hasTable('import_runs'));
            $previous = DB::getDefaultConnection();
            DB::setDefaultConnection('pgsql_isolated');
            try {
                $this->seed(DatabaseSeeder::class);
                config(['services.anime.provider' => 'jikan']);
                Notification::fake();
                $owner = User::factory()->create();
                $owner->assignRole('user');
                $viewer = User::factory()->create();
                $viewer->assignRole('user');
                $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id]);
                $review = $list->reviews()->create(['review' => 'PostgreSQL review', 'is_public' => true]);
                $viewer->following()->attach($owner->id);
                $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/feed')->assertOk()->assertJsonCount(1, 'data');
                $this->getJson('/api/v1/anime/franchises')->assertOk();
                $this->postJson("/api/v1/reviews/franchise/{$review->id}/like")->assertOk()->assertJsonPath('data.count', 1);
                $this->getJson("/api/v1/anime/lists/{$list->id}")->assertOk()->assertJsonPath('data.reviews.0.likes_count', 1);
                Notification::assertSentTo($owner, ReviewActivity::class);
            } finally {
                DB::setDefaultConnection($previous);
            }
        } finally {
            if (preg_match('/^favespace_test_[a-z0-9]{12}$/', $schema)) {
                $db->statement('DROP SCHEMA "'.$schema.'" CASCADE');
            }
            DB::purge('pgsql_isolated');
        }
    }
}
