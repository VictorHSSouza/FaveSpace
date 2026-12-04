<?php

namespace Tests\Feature;

use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Dotenv\Dotenv;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class BackendMigrationTest extends TestCase
{
    #[TestWith(['sqlite'])]
    #[TestWith(['pgsql'])]
    public function test_upgrade_preserves_versions_and_social_references_and_enforces_new_constraints(string $driver): void
    {
        $previous = DB::getDefaultConnection();
        $schema = null;
        $name = 'backend_upgrade';
        if ($driver === 'pgsql') {
            if (getenv('FAVESPACE_TEST_POSTGRES') !== '1') {
                $this->markTestSkipped('Enable isolated local PostgreSQL integration.');
            }
            $local = Dotenv::createArrayBacked(base_path())->safeLoad();
            if (($local['DB_CONNECTION'] ?? null) !== 'pgsql' || ! in_array($local['DB_HOST'] ?? '', ['localhost', '127.0.0.1', '::1'], true)) {
                $this->markTestSkipped('Only a local PostgreSQL is allowed.');
            }
            $schema = 'favespace_test_'.Str::lower(Str::random(12));
            $settings = array_merge(config('database.connections.pgsql'), [
                'url' => null, 'host' => $local['DB_HOST'], 'port' => $local['DB_PORT'] ?? 5432,
                'database' => $local['DB_DATABASE'], 'username' => $local['DB_USERNAME'], 'password' => $local['DB_PASSWORD'] ?? '', 'search_path' => $schema,
            ]);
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
                if (str_starts_with(basename($file), '2026_11_12_')) {
                    break;
                }
                (require $file)->up();
            }
            $attributes = FranchiseList::factory()->public()->make()->getAttributes();
            unset($attributes['visibility']);
            $listId = DB::table('franchise_lists')->insertGetId($attributes);
            $ownerId = $attributes['user_id'];
            $timestamp = '2026-10-20 12:34:56';
            $old = DB::table('franchise_list_reviews')->insertGetId(['franchise_list_id' => $listId, 'review' => 'Old public', 'is_public' => true, 'created_at' => $timestamp, 'updated_at' => $timestamp]);
            $current = DB::table('franchise_list_reviews')->insertGetId(['franchise_list_id' => $listId, 'review' => 'Current private', 'is_public' => false, 'created_at' => $timestamp, 'updated_at' => $timestamp]);
            $comment = DB::table('review_comments')->insertGetId(['user_id' => $ownerId, 'franchise_list_review_id' => $old, 'body' => 'Preserved']);
            $interaction = DB::table('review_interactions')->insertGetId(['user_id' => $ownerId, 'franchise_list_review_id' => $old, 'kind' => 'like']);
            $report = DB::table('content_reports')->insertGetId(['user_id' => $ownerId, 'franchise_list_review_id' => $old, 'original_target_type' => 'franchise_review', 'original_target_id' => $old, 'reason' => 'History']);
            $audiences = require database_path('migrations/2026_11_12_175747_add_audiences_and_close_friends.php');
            $versions = require database_path('migrations/2026_11_12_175749_create_review_publications.php');
            $audiences->up();
            $versions->up();
            $publication = DB::table('review_publications')->where('franchise_list_id', $listId)->first();
            $this->assertSame($current, (int) $publication->current_franchise_review_id);
            $this->assertDatabaseHas('franchise_list_reviews', ['id' => $old, 'version_number' => 1, 'visibility' => 'public', 'created_at' => $timestamp]);
            $this->assertDatabaseHas('franchise_list_reviews', ['id' => $current, 'version_number' => 2, 'visibility' => 'private']);
            $this->assertDatabaseHas('review_comments', ['id' => $comment, 'franchise_list_review_id' => $old]);
            $this->assertDatabaseHas('review_interactions', ['id' => $interaction, 'franchise_list_review_id' => $old]);
            $this->assertDatabaseHas('users', ['id' => $ownerId, 'visibility' => 'public']);
            (require database_path('migrations/2026_11_16_114125_separate_profile_privacy_and_add_follower_audiences.php'))->up();
            foreach (glob(database_path('migrations/2026_11_30_*.php')) as $latest) {
                (require $latest)->up();
            }
            // O código atual grava o aviso de spoiler em toda versão nova de review.
            (require database_path('migrations/2026_12_03_120000_add_spoiler_flags.php'))->up();
            // Os modelos de anime e personagem leem a descrição na tabela nova.
            (require database_path('migrations/2026_12_04_120000_create_descriptions_table.php'))->up();
            (require database_path('migrations/2026_12_04_120100_move_catalog_texts_to_descriptions.php'))->up();
            $this->seed(RolesAndPermissionsSeeder::class);
            config(['services.anime.provider' => 'jikan']);
            $viewer = User::factory()->create();
            $viewer->assignRole('user');
            $owner = User::findOrFail($ownerId);
            $owner->assignRole('user');
            $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/reviews/franchise/{$old}")->assertOk();
            $viewer->following()->attach($owner->id);
            $id = $this->actingAs($owner, 'sanctum')->postJson("/api/v1/users/{$viewer->id}/close-friends")->assertCreated()->json('data.id');
            $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/me/close-friend-invitations')->assertStatus(410);
            $this->actingAs($owner, 'sanctum')->patchJson("/api/v1/anime/lists/{$listId}", ['visibility' => 'close_friends', 'review' => 'New close version', 'review_visibility' => 'close_friends', 'expected_review_id' => $current])->assertOk()->assertJsonPath('data.reviews.0.version_number', 3);
            $this->actingAs($viewer, 'sanctum')->getJson("/api/v1/anime/lists/{$listId}")->assertOk();
            if ($driver === 'pgsql') {
                config(['database.connections.backend_probe' => $settings]);
                $probe = DB::connection('backend_probe');
                $probe->statement("SET lock_timeout = '100ms'");
                $db->beginTransaction();
                DB::table('franchise_lists')->where('id', $listId)->lockForUpdate()->first();
                DB::setDefaultConnection('backend_probe');
                Exceptions::fake([QueryException::class]);
                $this->actingAs($owner, 'sanctum')->patchJson("/api/v1/anime/lists/{$listId}", ['score' => 9])->assertServerError();
                Exceptions::assertReported(QueryException::class);
                DB::setDefaultConnection($name);
                $db->commit();
                $this->patchJson("/api/v1/anime/lists/{$listId}", ['score' => 9])->assertOk();
                DB::purge('backend_probe');
            }
            $other = FranchiseList::factory()->public()->create();
            $foreignReview = $other->reviews()->create(['review' => 'Foreign', 'visibility' => 'public']);
            $invalid = [
                fn () => DB::table('users')->where('id', $ownerId)->update(['visibility' => 'unknown']),
                fn () => DB::table('close_friend_memberships')->insert(['owner_id' => $ownerId, 'member_id' => $ownerId]),
                fn () => DB::table('close_friend_memberships')->insert(['owner_id' => $ownerId, 'member_id' => $viewer->id]),
                fn () => DB::table('close_friend_memberships')->insert(['owner_id' => $ownerId, 'member_id' => 999999]),
                fn () => DB::table('review_publications')->insert(['history_visibility' => 'public']),
                fn () => DB::table('review_publications')->where('id', $publication->id)->update(['current_franchise_review_id' => $foreignReview->id]),
                fn () => DB::table('franchise_list_reviews')->where('id', $old)->update(['review_publication_id' => $foreignReview->review_publication_id]),
                fn () => DB::table('franchise_list_reviews')->where('id', $old)->update(['version_number' => 2]),
            ];
            foreach ($invalid as $operation) {
                try {
                    DB::transaction($operation);
                    $this->fail('Invalid audience or publication relation must be rejected.');
                } catch (QueryException $exception) {
                    $this->assertNotEmpty($exception->getMessage());
                }
            }
            DB::table('franchise_lists')->where('id', $listId)->delete();
            $this->assertDatabaseMissing('review_publications', ['id' => $publication->id]);
            $this->assertDatabaseHas('content_reports', ['id' => $report, 'franchise_list_review_id' => null, 'original_target_id' => $old]);
            foreach ([$audiences, $versions] as $migration) {
                try {
                    $migration->down();
                    $this->fail('Destructive rollback must be refused.');
                } catch (RuntimeException $exception) {
                    $this->assertStringContainsString('rollback', $exception->getMessage());
                }
            }
        } finally {
            while ($db->transactionLevel() > 0) {
                $db->rollBack();
            }
            DB::setDefaultConnection($previous);
            DB::purge('backend_probe');
            if ($schema && preg_match('/^favespace_test_[a-z0-9]{12}$/', $schema)) {
                $db->statement('DROP SCHEMA "'.$schema.'" CASCADE');
            }
            DB::setDefaultConnection($previous);
            DB::purge($name);
        }
    }
}
