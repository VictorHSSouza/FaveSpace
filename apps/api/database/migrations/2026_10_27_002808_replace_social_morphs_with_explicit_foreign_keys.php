<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TARGETS = [
        'franchise_review' => ['franchise_list_reviews', 'franchise_list_review_id', 'App\\Models\\FranchiseListReview'],
        'anime_review' => ['anime_list_reviews', 'anime_list_review_id', 'App\\Models\\AnimeListReview'],
        'review_comment' => ['review_comments', 'review_comment_id', 'App\\Models\\ReviewComment'],
    ];

    public function up(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['sqlite', 'pgsql'], true)) {
            throw new LogicException('Explicit social references support PostgreSQL and SQLite.');
        }

        DB::transaction(function () use ($driver): void {
            if ($driver === 'pgsql') {
                DB::statement('LOCK TABLE review_comments, review_interactions, content_reports IN ACCESS EXCLUSIVE MODE');
            }
            $this->validateLegacy();
            $id = $driver === 'pgsql' ? 'BIGSERIAL PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
            $twoTargets = '(CASE WHEN franchise_list_review_id IS NOT NULL THEN 1 ELSE 0 END + CASE WHEN anime_list_review_id IS NOT NULL THEN 1 ELSE 0 END)';
            $threeTargets = '('.$twoTargets.' + CASE WHEN review_comment_id IS NOT NULL THEN 1 ELSE 0 END)';

            DB::statement("CREATE TABLE review_comments_v2 (
                id {$id},
                franchise_list_review_id BIGINT NULL REFERENCES franchise_list_reviews(id) ON DELETE CASCADE,
                anime_list_review_id BIGINT NULL REFERENCES anime_list_reviews(id) ON DELETE CASCADE,
                user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                parent_id BIGINT NULL REFERENCES review_comments_v2(id) ON DELETE CASCADE,
                body TEXT NOT NULL, contains_spoilers BOOLEAN NOT NULL DEFAULT FALSE,
                hidden_at TIMESTAMP NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
                CONSTRAINT comments_one_review CHECK ({$twoTargets} = 1)
            )");
            DB::statement("CREATE TABLE review_interactions_v2 (
                id {$id},
                franchise_list_review_id BIGINT NULL REFERENCES franchise_list_reviews(id) ON DELETE CASCADE,
                anime_list_review_id BIGINT NULL REFERENCES anime_list_reviews(id) ON DELETE CASCADE,
                review_comment_id BIGINT NULL REFERENCES review_comments_v2(id) ON DELETE CASCADE,
                user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                kind VARCHAR(10) NOT NULL,
                created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
                CONSTRAINT interactions_one_target CHECK ({$threeTargets} = 1),
                CONSTRAINT interactions_kind CHECK (kind IN ('like', 'share', 'favorite')),
                CONSTRAINT comment_favorites_only CHECK (review_comment_id IS NULL OR kind = 'favorite'),
                UNIQUE (franchise_list_review_id, user_id, kind),
                UNIQUE (anime_list_review_id, user_id, kind),
                UNIQUE (review_comment_id, user_id, kind)
            )");
            DB::statement("CREATE TABLE content_reports_v2 (
                id {$id},
                franchise_list_review_id BIGINT NULL REFERENCES franchise_list_reviews(id) ON DELETE SET NULL,
                anime_list_review_id BIGINT NULL REFERENCES anime_list_reviews(id) ON DELETE SET NULL,
                review_comment_id BIGINT NULL REFERENCES review_comments_v2(id) ON DELETE SET NULL,
                original_target_type VARCHAR(32) NOT NULL,
                original_target_id BIGINT NOT NULL,
                user_id BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
                reason VARCHAR(1000) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'open',
                moderator_id BIGINT NULL REFERENCES users(id) ON DELETE SET NULL,
                resolved_at TIMESTAMP NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
                CONSTRAINT reports_at_most_one_target CHECK ({$threeTargets} <= 1),
                CONSTRAINT reports_original_type CHECK (original_target_type IN ('franchise_review', 'anime_review', 'review_comment')),
                CONSTRAINT reports_original_id CHECK (original_target_id > 0),
                UNIQUE (original_target_type, original_target_id, user_id)
            )");

            $this->copy('review_comments', function (object $row): array {
                [, $column] = $this->target($row->review_type);
                $data = (array) $row;
                unset($data['review_type'], $data['review_id']);
                $data[$column] = $row->review_id;
                $data['parent_id'] = null;

                return $data;
            });
            DB::table('review_comments')->whereNotNull('parent_id')->orderBy('id')->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('review_comments_v2')->where('id', $row->id)->update(['parent_id' => $row->parent_id]);
                }
            });
            $this->copy('review_interactions', function (object $row): array {
                [, $column] = $this->target($row->review_type);
                $data = (array) $row;
                unset($data['review_type'], $data['review_id']);
                $data[$column] = $row->review_id;

                return $data;
            });
            $this->copy('content_reports', function (object $row): array {
                [$table, $column, , $alias] = $this->target($row->target_type);
                $data = (array) $row;
                unset($data['target_type'], $data['target_id']);
                $data['original_target_type'] = $alias;
                $data['original_target_id'] = $row->target_id;
                $data[$column] = DB::table($table === 'review_comments' ? 'review_comments_v2' : $table)->where('id', $row->target_id)->exists() ? $row->target_id : null;
                foreach (['user_id', 'moderator_id'] as $userColumn) {
                    if ($data[$userColumn] !== null && ! DB::table('users')->where('id', $data[$userColumn])->exists()) {
                        $data[$userColumn] = null;
                    }
                }

                return $data;
            });

            foreach (['content_reports', 'review_interactions', 'review_comments'] as $table) {
                Schema::drop($table);
            }
            foreach (['review_comments', 'review_interactions', 'content_reports'] as $table) {
                Schema::rename($table.'_v2', $table);
                if ($driver === 'pgsql') {
                    DB::statement("SELECT setval(pg_get_serial_sequence('{$table}', 'id'), COALESCE((SELECT MAX(id) FROM {$table}), 1), EXISTS(SELECT 1 FROM {$table}))");
                }
            }

            DB::statement('CREATE INDEX comments_franchise_review ON review_comments(franchise_list_review_id, id)');
            DB::statement('CREATE INDEX comments_anime_review ON review_comments(anime_list_review_id, id)');
            DB::statement('CREATE INDEX comments_parent ON review_comments(parent_id)');
            DB::statement('CREATE INDEX interactions_user_kind_created ON review_interactions(user_id, kind, created_at, id)');
            DB::statement('CREATE INDEX reports_status_id ON content_reports(status, id)');

            if ($driver === 'sqlite' && DB::select('PRAGMA foreign_key_check') !== []) {
                throw new LogicException('Foreign-key validation failed after social reference conversion.');
            }
        });
    }

    private function target(string $type): array
    {
        foreach (self::TARGETS as $alias => $target) {
            if ($type === $alias || $type === $target[2]) {
                return [...$target, $alias];
            }
        }
        throw new LogicException('Unknown legacy social target type: '.$type);
    }

    private function validateLegacy(): void
    {
        foreach (['review_comments', 'review_interactions', 'content_reports'] as $table) {
            $isReport = $table === 'content_reports';
            DB::table($table)->orderBy('id')->chunkById(100, function ($rows) use ($table, $isReport): void {
                foreach ($rows as $row) {
                    [$targetTable, , , $alias] = $this->target($isReport ? $row->target_type : $row->review_type);
                    $targetId = $isReport ? $row->target_id : $row->review_id;
                    if ($targetId < 1 || (! $isReport && ! DB::table($targetTable)->where('id', $targetId)->exists())) {
                        throw new LogicException("Orphan or invalid target in {$table} row {$row->id}.");
                    }
                    if (! $isReport && ! DB::table('users')->where('id', $row->user_id)->exists()) {
                        throw new LogicException("Orphan user in {$table} row {$row->id}.");
                    }
                    if ($table === 'review_interactions' && (! in_array($row->kind, ['like', 'share', 'favorite'], true) || ($alias === 'review_comment' && $row->kind !== 'favorite'))) {
                        throw new LogicException("Invalid kind in {$table} row {$row->id}.");
                    }
                    if ($table === 'review_comments') {
                        if ($alias === 'review_comment') {
                            throw new LogicException("A comment cannot target a comment as its review: row {$row->id}.");
                        }
                        if ($row->parent_id !== null) {
                            $parent = DB::table('review_comments')->where('id', $row->parent_id)->first();
                            if (! $parent || $parent->parent_id !== null || $this->target($parent->review_type)[3] !== $alias || $parent->review_id !== $row->review_id) {
                                throw new LogicException("Invalid comment parent in row {$row->id}.");
                            }
                        }
                    }
                }
            });
            if ($table !== 'review_comments') {
                foreach (self::TARGETS as $alias => $target) {
                    $typeColumn = $isReport ? 'target_type' : 'review_type';
                    $idColumn = $isReport ? 'target_id' : 'review_id';
                    $groups = [$idColumn, 'user_id', ...($isReport ? [] : ['kind'])];
                    $duplicate = DB::table($table)->whereIn($typeColumn, [$alias, $target[2]])
                        ->select($groups)->groupBy($groups)->havingRaw('COUNT(*) > 1')->first();
                    if ($duplicate) {
                        throw new LogicException("Duplicate legacy target in {$table} for user {$duplicate->user_id}.");
                    }
                }
            }
        }
    }

    private function copy(string $table, callable $map): void
    {
        DB::table($table)->orderBy('id')->chunkById(50, function ($rows) use ($table, $map): void {
            foreach ($rows as $row) {
                DB::table($table.'_v2')->insert($map($row));
            }
        });
    }

    public function down(): void
    {
        throw new LogicException('Social reference conversion is not automatically reversible. Use a forward migration or restore a verified backup; no data was removed.');
    }
};
