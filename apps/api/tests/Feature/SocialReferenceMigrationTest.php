<?php

namespace Tests\Feature;

use App\Models\AnimeList;
use App\Models\FranchiseList;
use Dotenv\Dotenv;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SocialReferenceMigrationTest extends TestCase
{
    private string $conversion = '2026_10_27_002808_replace_social_morphs_with_explicit_foreign_keys.php';

    #[TestWith(['sqlite'])]
    #[TestWith(['pgsql'])]
    public function test_restricoes_instaladas_nos_dois_bancos(string $driver): void
    {
        $this->isolated($driver, function (): void {
            [$list, $review, $animeReview] = $this->legacyFixture();
            (require database_path('migrations/'.$this->conversion))->up();
            (require database_path('migrations/2026_10_27_002809_create_catalog_favorites_and_folders_tables.php'))->up();
            $user = $list->user_id;
            $comment = DB::table('review_comments')->insertGetId(['user_id' => $user, 'franchise_list_review_id' => $review->id, 'body' => 'Comment']);
            $folder = DB::table('favorite_folders')->insertGetId(['user_id' => $user, 'name' => 'Private']);
            $valid = ['user_id' => $user, 'franchise_list_review_id' => $review->id, 'kind' => 'favorite'];
            DB::table('review_interactions')->insert($valid);
            $invalid = [
                ['review_interactions', ['user_id' => $user, 'kind' => 'like']],
                ['review_interactions', [...$valid, 'anime_list_review_id' => $animeReview->id]],
                ['review_interactions', [...$valid, 'franchise_list_review_id' => 99999]],
                ['review_interactions', [...$valid, 'kind' => 'invalid']],
                ['review_interactions', $valid],
                ['review_interactions', ['user_id' => $user, 'review_comment_id' => $comment, 'kind' => 'share']],
                ['review_comments', ['user_id' => $user, 'body' => 'No target']],
                ['review_comments', ['user_id' => $user, 'body' => 'Two targets', 'franchise_list_review_id' => $review->id, 'anime_list_review_id' => $animeReview->id]],
                ['content_reports', ['user_id' => $user, 'original_target_type' => 'franchise_review', 'original_target_id' => $review->id, 'reason' => 'Two targets', 'franchise_list_review_id' => $review->id, 'review_comment_id' => $comment]],
                ['catalog_favorites', ['user_id' => $user]],
                ['catalog_favorites', ['user_id' => $user, 'anime_id' => 99999]],
                ['catalog_favorites', ['user_id' => $user, 'franchise_list_id' => $list->id, 'franchise_id' => $list->franchise_id]],
                ['catalog_favorites', ['user_id' => $user, 'franchise_id' => $list->franchise_id, 'folder_id' => $folder]],
            ];
            foreach ($invalid as [$table, $row]) {
                try {
                    DB::transaction(fn () => DB::table($table)->insert($row));
                    $this->fail('Database must reject invalid references in '.$table);
                } catch (QueryException $exception) {
                    $this->assertNotEmpty($exception->getMessage());
                }
            }
            $favorite = DB::table('catalog_favorites')->insertGetId(['user_id' => $user, 'franchise_list_id' => $list->id, 'folder_id' => $folder]);
            DB::table('favorite_folders')->where('id', $folder)->delete();
            $this->assertDatabaseHas('catalog_favorites', ['id' => $favorite, 'folder_id' => null]);
            DB::table('franchise_lists')->where('id', $list->id)->delete();
            $this->assertDatabaseCount('catalog_favorites', 0);
        });
    }

    #[TestWith(['sqlite'])]
    #[TestWith(['pgsql'])]
    public function test_conversao_preserva_ids_autores_timestamps_respostas_e_denuncias(string $driver): void
    {
        $this->isolated($driver, function (): void {
            [$list, $review, $animeReview] = $this->legacyFixture();
            $timestamp = '2026-10-20 12:34:56';
            DB::table('review_comments')->insert([
                ['id' => 71, 'review_type' => 'franchise_review', 'review_id' => $review->id, 'user_id' => $list->user_id, 'body' => 'Root', 'parent_id' => null, 'created_at' => $timestamp, 'updated_at' => $timestamp],
                ['id' => 72, 'review_type' => 'App\\Models\\FranchiseListReview', 'review_id' => $review->id, 'user_id' => $list->user_id, 'body' => 'Reply', 'parent_id' => 71, 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ]);
            DB::table('review_interactions')->insert([
                ['id' => 81, 'review_type' => 'App\\Models\\AnimeListReview', 'review_id' => $animeReview->id, 'user_id' => $list->user_id, 'kind' => 'share', 'created_at' => $timestamp, 'updated_at' => $timestamp],
                ['id' => 82, 'review_type' => 'review_comment', 'review_id' => 72, 'user_id' => $list->user_id, 'kind' => 'favorite', 'created_at' => $timestamp, 'updated_at' => $timestamp],
            ]);
            DB::table('content_reports')->insert([
                ['id' => 91, 'target_type' => 'App\\Models\\ReviewComment', 'target_id' => 72, 'user_id' => $list->user_id, 'reason' => 'Existing comment', 'status' => 'resolved', 'moderator_id' => $list->user_id, 'resolved_at' => $timestamp],
                ['id' => 92, 'target_type' => 'anime_review', 'target_id' => 99999, 'user_id' => $list->user_id, 'reason' => 'Deleted target', 'status' => 'open', 'moderator_id' => null, 'resolved_at' => null],
            ]);
            $migration = require database_path('migrations/'.$this->conversion);
            $migration->up();
            $this->assertDatabaseHas('review_comments', ['id' => 72, 'franchise_list_review_id' => $review->id, 'parent_id' => 71, 'body' => 'Reply', 'user_id' => $list->user_id, 'created_at' => $timestamp]);
            $this->assertDatabaseHas('review_interactions', ['id' => 81, 'anime_list_review_id' => $animeReview->id, 'kind' => 'share', 'created_at' => $timestamp]);
            $this->assertDatabaseHas('review_interactions', ['id' => 82, 'review_comment_id' => 72, 'kind' => 'favorite']);
            $this->assertDatabaseHas('content_reports', ['id' => 92, 'original_target_type' => 'anime_review', 'original_target_id' => 99999, 'anime_list_review_id' => null]);
            $this->assertFalse(Schema::hasColumn('review_comments', 'review_type'));
            $next = DB::table('review_comments')->insertGetId(['franchise_list_review_id' => $review->id, 'user_id' => $list->user_id, 'body' => 'Next']);
            $this->assertGreaterThan(72, $next);
            DB::table('franchise_list_reviews')->where('id', $review->id)->delete();
            $this->assertDatabaseCount('review_comments', 0);
            $this->assertDatabaseHas('content_reports', ['id' => 91, 'review_comment_id' => null, 'original_target_id' => 72, 'reason' => 'Existing comment', 'status' => 'resolved', 'moderator_id' => $list->user_id, 'resolved_at' => $timestamp]);
            DB::table('users')->where('id', $list->user_id)->delete();
            $this->assertDatabaseHas('content_reports', ['id' => 91, 'user_id' => null, 'moderator_id' => null]);
            $this->expectException(LogicException::class);
            $migration->down();
        });
    }

    #[TestWith(['unknown'])]
    #[TestWith(['orphan'])]
    #[TestWith(['duplicate'])]
    #[TestWith(['kind'])]
    #[TestWith(['comment_orphan'])]
    #[TestWith(['parent'])]
    public function test_conversao_recusa_dados_invalidos_sem_descartar_registros(string $invalid): void
    {
        $this->isolated('sqlite', function () use ($invalid): void {
            [$list, $review] = $this->legacyFixture();
            $row = ['review_type' => 'franchise_review', 'review_id' => $review->id, 'user_id' => $list->user_id, 'kind' => 'like'];
            match ($invalid) {
                'unknown' => $row['review_type'] = 'unknown',
                'orphan' => $row['review_id'] = 99999,
                'kind' => $row['kind'] = 'invalid',
                default => null,
            };
            DB::table('review_interactions')->insert($row);
            if ($invalid === 'duplicate') {
                DB::table('review_interactions')->insert([...$row, 'review_type' => 'App\\Models\\FranchiseListReview']);
            }
            if (in_array($invalid, ['comment_orphan', 'parent'], true)) {
                DB::table('review_comments')->insert(['id' => 11, 'review_type' => 'franchise_review', 'review_id' => $invalid === 'comment_orphan' ? 99999 : $review->id, 'user_id' => $list->user_id, 'body' => 'Root']);
                if ($invalid === 'parent') {
                    DB::table('review_comments')->insert(['id' => 12, 'review_type' => 'franchise_review', 'review_id' => $review->id, 'user_id' => $list->user_id, 'body' => 'Reply', 'parent_id' => 11]);
                    DB::table('review_comments')->insert(['id' => 13, 'review_type' => 'franchise_review', 'review_id' => $review->id, 'user_id' => $list->user_id, 'body' => 'Too deep', 'parent_id' => 12]);
                }
            }
            try {
                (require database_path('migrations/'.$this->conversion))->up();
                $this->fail('Invalid legacy data must abort conversion.');
            } catch (LogicException $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
            $this->assertTrue(Schema::hasColumn('review_interactions', 'review_type'));
            $this->assertDatabaseCount('review_interactions', $invalid === 'duplicate' ? 2 : 1);
            $this->assertFalse(Schema::hasTable('review_comments_v2'));
        });
    }

    public function test_rollback_de_favoritos_preenchidos_e_recusado(): void
    {
        $this->isolated('sqlite', function (): void {
            [$list] = $this->legacyFixture();
            (require database_path('migrations/'.$this->conversion))->up();
            $migration = require database_path('migrations/2026_10_27_002809_create_catalog_favorites_and_folders_tables.php');
            $migration->up();
            DB::table('favorite_folders')->insert(['user_id' => $list->user_id, 'name' => 'Keep']);
            try {
                $migration->down();
                $this->fail('Rollback must preserve folders.');
            } catch (LogicException) {
                $this->assertDatabaseCount('favorite_folders', 1);
            }
        });
    }

    #[TestWith(['sqlite'])]
    #[TestWith(['pgsql'])]
    public function test_favoritos_existentes_ficam_ao_incluir_personagens(string $driver): void
    {
        $this->isolated($driver, function (): void {
            [$list] = $this->legacyFixture();
            (require database_path('migrations/'.$this->conversion))->up();
            (require database_path('migrations/2026_10_27_002809_create_catalog_favorites_and_folders_tables.php'))->up();
            $folder = DB::table('favorite_folders')->insertGetId(['user_id' => $list->user_id, 'name' => 'Keep']);
            $kept = DB::table('catalog_favorites')->insertGetId(['user_id' => $list->user_id, 'franchise_list_id' => $list->id, 'folder_id' => $folder, 'created_at' => '2026-11-01 10:00:00']);
            $migration = require database_path('migrations/2027_01_02_100000_add_character_to_catalog_favorites.php');
            $migration->up();
            $this->assertDatabaseHas('catalog_favorites', ['id' => $kept, 'franchise_list_id' => $list->id, 'folder_id' => $folder, 'created_at' => '2026-11-01 10:00:00']);

            $migration->down();
            $this->assertFalse(Schema::hasColumn('catalog_favorites', 'character_id'));
            $migration->up();
            $character = DB::table('characters')->insertGetId(['external_id' => 1, 'source' => 'jikan', 'name' => 'Hero']);
            $favorite = ['user_id' => $list->user_id, 'character_id' => $character];
            DB::table('catalog_favorites')->insert($favorite);
            foreach ([$favorite, [...$favorite, 'franchise_id' => $list->franchise_id], ['user_id' => $list->user_id]] as $row) {
                try {
                    DB::transaction(fn () => DB::table('catalog_favorites')->insert($row));
                    $this->fail('Database must keep one target per favorite, without duplicates.');
                } catch (QueryException $exception) {
                    $this->assertNotEmpty($exception->getMessage());
                }
            }
            try {
                $migration->down();
                $this->fail('Rollback must preserve character favorites.');
            } catch (LogicException) {
                $this->assertDatabaseCount('catalog_favorites', 2);
            }
            DB::table('characters')->where('id', $character)->delete();
            $this->assertDatabaseCount('catalog_favorites', 1);
        });
    }

    private function legacyFixture(): array
    {
        $attributes = FranchiseList::factory()->public()->make()->getAttributes();
        unset($attributes['visibility']);
        $listId = DB::table('franchise_lists')->insertGetId($attributes);
        $list = DB::table('franchise_lists')->find($listId);
        $review = (object) ['id' => DB::table('franchise_list_reviews')->insertGetId(['franchise_list_id' => $listId, 'review' => 'Legacy', 'is_public' => true])];
        $season = AnimeList::factory()->make(['franchise_list_id' => $listId])->getAttributes();
        $seasonId = DB::table('anime_lists')->insertGetId($season);
        $animeReview = (object) ['id' => DB::table('anime_list_reviews')->insertGetId(['anime_list_id' => $seasonId, 'review' => 'Anime legacy', 'is_public' => true])];

        return [$list, $review, $animeReview];
    }

    private function isolated(string $driver, callable $test): void
    {
        $previous = DB::getDefaultConnection();
        $schema = null;
        $name = 'social_migration_isolated';
        if ($driver === 'pgsql') {
            if (getenv('FAVESPACE_TEST_POSTGRES') !== '1') {
                $this->markTestSkipped('Enable FAVESPACE_TEST_POSTGRES=1 for isolated local PostgreSQL.');
            }
            $local = Dotenv::createArrayBacked(base_path())->safeLoad();
            if (($local['DB_CONNECTION'] ?? null) !== 'pgsql' || ! in_array($local['DB_HOST'] ?? '', ['localhost', '127.0.0.1', '::1'], true)) {
                $this->markTestSkipped('Only a local PostgreSQL connection is allowed.');
            }
            $schema = 'favespace_test_'.Str::lower(Str::random(12));
            $connection = array_merge(config('database.connections.pgsql'), [
                'url' => null, 'host' => $local['DB_HOST'], 'port' => $local['DB_PORT'] ?? 5432,
                'database' => $local['DB_DATABASE'], 'username' => $local['DB_USERNAME'], 'password' => $local['DB_PASSWORD'] ?? '',
                'search_path' => $schema,
            ]);
        } else {
            $connection = array_merge(config('database.connections.sqlite'), ['database' => ':memory:', 'url' => null]);
        }
        config(["database.connections.{$name}" => $connection]);
        DB::setDefaultConnection($name);
        $db = DB::connection();
        try {
            if ($schema) {
                $db->statement('CREATE SCHEMA "'.$schema.'"');
            }
            $files = glob(database_path('migrations/*.php'));
            sort($files);
            foreach ($files as $file) {
                if (basename($file) === $this->conversion) {
                    break;
                }
                (require $file)->up();
            }
            $test();
        } finally {
            if ($schema && preg_match('/^favespace_test_[a-z0-9]{12}$/', $schema)) {
                $db->statement('DROP SCHEMA "'.$schema.'" CASCADE');
            }
            DB::setDefaultConnection($previous);
            DB::purge($name);
        }
    }
}
