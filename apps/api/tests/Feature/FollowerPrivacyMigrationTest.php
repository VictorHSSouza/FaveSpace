<?php

namespace Tests\Feature;

use App\Models\ModerationEvent;
use App\Models\User;
use App\Notifications\CloseFriendInvited;
use Database\Seeders\RolesAndPermissionsSeeder;
use Dotenv\Dotenv;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class FollowerPrivacyMigrationTest extends TestCase
{
    #[TestWith(['sqlite'])]
    #[TestWith(['pgsql'])]
    public function test_upgrade_preserves_eligibility_references_constraints_and_serializes_writers(string $driver): void
    {
        $previous = DB::getDefaultConnection();
        $schema = null;
        if ($driver === 'pgsql') {
            if (getenv('FAVESPACE_TEST_POSTGRES') !== '1') {
                $this->markTestSkipped('Enable isolated PostgreSQL tests.');
            }
            $local = Dotenv::createArrayBacked(base_path())->safeLoad();
            if (($local['DB_CONNECTION'] ?? null) !== 'pgsql' || ! in_array($local['DB_HOST'] ?? '', ['localhost', '127.0.0.1', '::1'], true)) {
                $this->markTestSkipped('Only local PostgreSQL is allowed.');
            }
            $schema = 'favespace_test_'.Str::lower(Str::random(12));
            $settings = array_merge(config('database.connections.pgsql'), ['url' => null, 'host' => $local['DB_HOST'], 'port' => $local['DB_PORT'] ?? 5432, 'database' => $local['DB_DATABASE'], 'username' => $local['DB_USERNAME'], 'password' => $local['DB_PASSWORD'] ?? '', 'search_path' => $schema]);
        } else {
            $settings = array_merge(config('database.connections.sqlite'), ['url' => null, 'database' => ':memory:']);
        }
        config(['database.connections.follower_upgrade' => $settings]);
        DB::setDefaultConnection('follower_upgrade');
        $db = DB::connection();
        try {
            if ($schema) {
                $db->statement('CREATE SCHEMA "'.$schema.'"');
            }
            $migrationFile = '2026_11_16_114125_separate_profile_privacy_and_add_follower_audiences.php';
            $files = glob(database_path('migrations/*.php'));
            sort($files);
            foreach ($files as $file) {
                if (basename($file) === $migrationFile) {
                    break;
                } (require $file)->up();
            }
            $time = '2026-11-01 12:00:00';
            foreach (['public', 'private', 'friends', 'close_friends', 'public', 'public', 'public', 'public'] as $index => $visibility) {
                DB::table('users')->insert(['id' => $index + 1, 'name' => 'Legacy '.$index, 'email' => 'legacy'.$index.'@example.test', 'password' => 'test-hash', 'email_verified_at' => $time, 'visibility' => $visibility]);
            }
            $pairs = [[5, 1], [5, 2], [5, 3], [3, 5], [6, 3], [7, 3], [6, 4], [7, 4], [4, 7]];
            foreach ($pairs as $index => [$follower,$following]) {
                DB::table('follows')->insert(['id' => $index + 50, 'follower_id' => $follower, 'following_id' => $following, 'created_at' => $time, 'updated_at' => $time]);
            }
            $members = [[3, 6, $time], [4, 6, $time], [1, 5, null], [3, 8, $time], [2, 5, $time]];
            foreach ($members as $index => [$owner,$member,$accepted]) {
                DB::table('close_friend_memberships')->insert(['id' => $index + 70, 'owner_id' => $owner, 'member_id' => $member, 'accepted_at' => $accepted, 'created_at' => $time, 'updated_at' => $time]);
            }
            $notifications = [];
            foreach ([70, 72, 73, 74] as $membership) {
                $id = (string) Str::uuid();
                $notifications[$membership] = $id;
                DB::table('notifications')->insert(['id' => $id, 'type' => CloseFriendInvited::class, 'notifiable_type' => User::class, 'notifiable_id' => 6, 'data' => json_encode(['membership_id' => $membership]), 'social_kind' => 'close_friend_invitation', 'actor_id' => 3, 'close_friend_membership_id' => $membership]);
            }
            $franchise = DB::table('franchises')->insertGetId(['source' => 'jikan', 'title' => 'Legacy anime']);
            $anime = DB::table('animes')->insertGetId(['source' => 'jikan', 'external_id' => 987654, 'franchise_id' => $franchise, 'title' => 'Legacy anime']);
            DB::table('franchises')->where('id', $franchise)->update(['representative_anime_id' => $anime]);
            $list = DB::table('franchise_lists')->insertGetId(['user_id' => 3, 'franchise_id' => $franchise, 'visibility' => 'public', 'is_public' => true, 'created_at' => $time]);
            $publication = DB::table('review_publications')->insertGetId(['franchise_list_id' => $list, 'history_visibility' => 'public']);
            $review = DB::table('franchise_list_reviews')->insertGetId(['franchise_list_id' => $list, 'review_publication_id' => $publication, 'version_number' => 1, 'review' => 'Preserve this text', 'visibility' => 'public', 'is_public' => true, 'created_at' => $time, 'updated_at' => $time]);
            DB::table('review_publications')->where('id', $publication)->update(['current_franchise_review_id' => $review]);
            $comment = DB::table('review_comments')->insertGetId(['user_id' => 5, 'franchise_list_review_id' => $review, 'body' => 'Keep comment']);
            $interaction = DB::table('review_interactions')->insertGetId(['user_id' => 5, 'franchise_list_review_id' => $review, 'kind' => 'favorite']);
            $report = DB::table('content_reports')->insertGetId(['user_id' => 5, 'franchise_list_review_id' => $review, 'original_target_type' => 'franchise_review', 'original_target_id' => $review, 'reason' => 'Keep report']);
            $audit = ModerationEvent::record(User::findOrFail(3), 'user_suspended', 'Migration audit', 'user', 5, ['suspended' => false], ['suspended' => true], 5);
            if ($driver === 'pgsql') {
                foreach (['users', 'follows', 'close_friend_memberships'] as $table) {
                    DB::statement("SELECT setval(pg_get_serial_sequence('{$table}', 'id'), (SELECT MAX(id) FROM {$table}))");
                }
            }
            $migration = require database_path('migrations/'.$migrationFile);
            $migration->up();
            $this->assertDatabaseCount('follows', 6);
            $this->assertDatabaseCount('follow_requests', 3);
            foreach ([[5, 2], [7, 3], [7, 4]] as [$follower,$target]) {
                $this->assertDatabaseHas('follow_requests', ['requester_id' => $follower, 'target_id' => $target, 'created_at' => $time]);
                $this->assertDatabaseMissing('follows', ['follower_id' => $follower, 'following_id' => $target]);
            }
            $this->assertDatabaseHas('follows', ['id' => 52, 'follower_id' => 5, 'following_id' => 3]);
            $this->assertDatabaseCount('close_friend_memberships', 2);
            $this->assertDatabaseHas('close_friend_memberships', ['id' => 70, 'follow_id' => 54, 'accepted_at' => $time]);
            $this->assertDatabaseHas('notifications', ['id' => $notifications[70], 'close_friend_membership_id' => 70]);
            $this->assertDatabaseHas('notifications', ['id' => $notifications[73], 'close_friend_membership_id' => null]);
            $this->assertSame(['membership_id' => 73], json_decode(DB::table('notifications')->where('id', $notifications[73])->value('data'), true));
            $this->assertDatabaseHas('franchise_list_reviews', ['id' => $review, 'visibility' => 'followers', 'review' => 'Preserve this text', 'updated_at' => $time]);
            $this->assertDatabaseHas('review_publications', ['id' => $publication, 'history_visibility' => 'followers', 'current_franchise_review_id' => $review]);
            $this->assertDatabaseHas('review_comments', ['id' => $comment]);
            $this->assertDatabaseHas('review_interactions', ['id' => $interaction]);
            $this->seed(RolesAndPermissionsSeeder::class);
            config(['services.anime.provider' => 'jikan']);
            foreach ([3, 5, 6, 7] as $id) {
                User::findOrFail($id)->assignRole('user');
            }
            $current = [...glob(database_path('migrations/2026_11_30_*.php')), database_path('migrations/2026_12_19_100000_add_activity_notices_to_follows.php')];
            foreach ($current as $latest) {
                (require $latest)->up();
            }
            $this->actingAs(User::findOrFail(5), 'sanctum')->getJson("/api/v1/reviews/franchise/{$review}")->assertOk();
            $this->actingAs(User::findOrFail(7), 'sanctum')->getJson("/api/v1/reviews/franchise/{$review}")->assertNotFound();
            $invalid = [
                fn () => DB::table('users')->where('id', 3)->update(['visibility' => 'friends']),
                fn () => DB::table('franchise_list_reviews')->where('id', $review)->update(['visibility' => 'unknown']),
                fn () => DB::table('follow_requests')->insert(['requester_id' => 5, 'target_id' => 5]),
                fn () => DB::table('follow_requests')->insert(['requester_id' => 5, 'target_id' => 2]),
                fn () => DB::table('close_friend_memberships')->insert(['owner_id' => 1, 'member_id' => 8, 'follow_id' => 54, 'accepted_at' => $time]),
                fn () => DB::table('franchise_list_reviews')->where('id', $review)->update(['review_publication_id' => null]),
                fn () => DB::table('moderation_events')->where('id', $audit->id)->update(['reason' => 'Tampered']),
            ];
            foreach ($invalid as $operation) {
                try {
                    DB::transaction($operation);
                    $this->fail('Invalid relation or audience must be rejected.');
                } catch (QueryException $exception) {
                    $this->assertNotEmpty($exception->getMessage());
                }
            }
            if ($driver === 'pgsql') {
                $this->concurrentWriters($settings, $db, $list);
            }
            DB::table('follows')->where('id', 54)->delete();
            $this->assertDatabaseMissing('close_friend_memberships', ['id' => 70]);
            $this->assertDatabaseHas('notifications', ['id' => $notifications[70], 'close_friend_membership_id' => null]);
            DB::table('franchise_lists')->where('id', $list)->delete();
            $this->assertDatabaseHas('content_reports', ['id' => $report, 'franchise_list_review_id' => null, 'original_target_id' => $review]);
            if ($driver === 'sqlite') {
                $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
            }
            try {
                $migration->down();
                $this->fail('Unsafe rollback must be refused.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('rollback', $exception->getMessage());
            }
        } finally {
            while ($db->transactionLevel() > 0) {
                $db->rollBack();
            }
            DB::setDefaultConnection($previous);
            DB::purge('follower_probe');
            if ($schema && preg_match('/^favespace_test_[a-z0-9]{12}$/', $schema)) {
                $db->statement('DROP SCHEMA "'.$schema.'" CASCADE');
            }
            DB::purge('follower_upgrade');
        }
    }

    private function concurrentWriters(array $settings, $db, int $list): void
    {
        config(['database.connections.follower_probe' => $settings]);
        $probe = DB::connection('follower_probe');
        $probe->statement("SET lock_timeout = '100ms'");
        $owner = User::findOrFail(3);
        $requester = User::factory()->create();
        $requester->assignRole('user');
        $id = $this->actingAs($requester, 'sanctum')->postJson('/api/v1/users/3/follow')->assertStatus(202)->json('data.follow_request_id');
        $db->beginTransaction();
        DB::table('users')->where('id', 3)->lockForUpdate()->first();
        DB::setDefaultConnection('follower_probe');
        Exceptions::fake([QueryException::class]);
        $this->actingAs($owner, 'sanctum')->patchJson("/api/v1/anime/lists/{$list}", ['score' => 8])->assertServerError();
        $this->patchJson("/api/v1/follow-requests/{$id}", ['decision' => 'accepted'])->assertServerError();
        $this->putJson('/api/v1/profile/me', ['visibility' => 'public'])->assertServerError();
        $this->postJson('/api/v1/users/'.$requester->id.'/block')->assertServerError();
        Exceptions::assertReported(QueryException::class);
        DB::setDefaultConnection('follower_upgrade');
        $db->commit();
        $this->putJson('/api/v1/profile/me', ['visibility' => 'public'])->assertOk();
        $this->patchJson("/api/v1/follow-requests/{$id}", ['decision' => 'accepted'])->assertNotFound();
        $this->assertDatabaseHas('follows', ['follower_id' => $requester->id, 'following_id' => 3]);
        $this->putJson('/api/v1/profile/me', ['visibility' => 'private'])->assertOk();
        $this->patchJson("/api/v1/anime/lists/{$list}", ['visibility' => 'public'])->assertUnprocessable();
    }
}
