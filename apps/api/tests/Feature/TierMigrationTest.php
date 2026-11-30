<?php

namespace Tests\Feature;

use App\Models\FranchiseList;
use App\Models\User;
use App\Services\TierService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Dotenv\Dotenv;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TierMigrationTest extends TestCase
{
    #[TestWith(['sqlite'])] #[TestWith(['pgsql'])]
    public function test_upgrade_preserves_social_references_and_backfills_tiers(string $driver): void
    {
        $previous = DB::getDefaultConnection();
        $schema = null;
        $name = 'tier_upgrade';
        if ($driver === 'pgsql') {
            if (getenv('FAVESPACE_TEST_POSTGRES') !== '1') {
                $this->markTestSkipped('Enable isolated PostgreSQL tests.');
            }
            $local = Dotenv::createArrayBacked(base_path())->safeLoad();
            if (($local['DB_CONNECTION'] ?? null) !== 'pgsql' || ! in_array($local['DB_HOST'] ?? '', ['127.0.0.1', 'localhost', '::1'], true)) {
                $this->markTestSkipped('Only local PostgreSQL is allowed.');
            }
            $schema = 'favespace_tiers_'.Str::lower(Str::random(12));
            $settings = array_merge(config('database.connections.pgsql'), ['url' => null, 'host' => $local['DB_HOST'], 'port' => $local['DB_PORT'] ?? 5432, 'database' => $local['DB_DATABASE'], 'username' => $local['DB_USERNAME'], 'password' => $local['DB_PASSWORD'] ?? '', 'search_path' => $schema]);
        } else {
            $settings = array_merge(config('database.connections.sqlite'), ['url' => null, 'database' => ':memory:']);
        }
        config(['database.connections.'.$name => $settings]);
        DB::setDefaultConnection($name);
        $db = DB::connection();
        try {
            if ($schema) {
                $db->statement('CREATE SCHEMA "'.$schema.'"');
            }
            $files = glob(database_path('migrations/*.php'));
            sort($files);
            foreach ($files as $file) {
                if (str_starts_with(basename($file), '2026_11_30_')) {
                    break;
                }(require $file)->up();
            }
            config(['services.anime.provider' => 'jikan']);
            $list = FranchiseList::factory()->public()->create(['score' => 4, 'updated_at' => '2026-01-01 12:00:00']);
            $review = $list->reviews()->create(['review' => 'Preserved text', 'is_public' => true]);
            $comment = $review->comments()->create(['user_id' => $list->user_id, 'body' => 'Preserved comment']);
            $review->interactions()->create(['user_id' => $list->user_id, 'kind' => 'favorite']);
            foreach ($files as $file) {
                if (str_starts_with(basename($file), '2026_11_30_')) {
                    (require $file)->up();
                }
            }
            $this->assertSame('E', $list->fresh()->tier->name);
            $this->assertDatabaseHas('franchise_lists', ['id' => $list->id, 'updated_at' => '2026-01-01 12:00:00']);
            $this->assertDatabaseHas('review_comments', ['id' => $comment->id, 'franchise_list_review_id' => $review->id, 'body' => 'Preserved comment']);
            $this->assertDatabaseCount('review_interactions', 1);
            $this->assertDatabaseHas('franchise_list_reviews', ['id' => $review->id, 'review' => 'Preserved text']);
            if ($driver === 'sqlite') {
                $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
            }

            if ($driver === 'pgsql') {
                $this->seed(RolesAndPermissionsSeeder::class);
                $owner = User::findOrFail($list->user_id);
                $owner->assignRole('user');
                $scale = TierService::ensure($owner->id, 'franchise')->load('tiers');
                config(['database.connections.tier_probe' => $settings]);
                $probe = DB::connection('tier_probe');
                $probe->statement("SET lock_timeout='100ms'");
                $db->beginTransaction();
                DB::table('users')->where('id', $owner->id)->lockForUpdate()->first();
                DB::setDefaultConnection('tier_probe');
                Exceptions::fake([QueryException::class]);
                $this->actingAs($owner, 'sanctum')->putJson('/api/v1/me/tier-settings/franchise', ['expected_revision' => $scale->revision, 'tiers' => $scale->tiers->toArray()])->assertServerError();
                Exceptions::assertReported(QueryException::class);
                DB::setDefaultConnection($name);
                $db->rollBack();
                DB::purge('tier_probe');
            }
            foreach ($files as $file) {
                if (str_starts_with(basename($file), '2026_11_30_')) {
                    try {
                        (require $file)->down();
                        $this->fail('Destructive rollback must fail.');
                    } catch (\RuntimeException $e) {
                        $this->assertStringContainsString('rollback', $e->getMessage());
                    }
                }
            }
        } finally {
            while ($db->transactionLevel() > 0) {
                $db->rollBack();
            }DB::setDefaultConnection($previous);
            if ($schema) {
                $db->statement('DROP SCHEMA "'.$schema.'" CASCADE');
            }DB::purge($name);
        }
    }
}
