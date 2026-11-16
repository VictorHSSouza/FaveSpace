<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    private array $audienceTables = ['franchise_lists', 'franchise_list_reviews', 'anime_list_reviews', 'anime_videos', 'review_publications'];

    public function up(): void
    {
        $sqlite = DB::getDriverName() === 'sqlite';
        if ($sqlite) {
            Schema::disableForeignKeyConstraints();
            DB::statement('PRAGMA legacy_alter_table = ON');
        }
        try {
            DB::transaction(function () use ($sqlite): void {
                if (! $sqlite) {
                    DB::statement('LOCK TABLE users, follows, close_friend_memberships, franchise_lists, franchise_list_reviews, anime_list_reviews, anime_videos, review_publications, notifications IN ACCESS EXCLUSIVE MODE');
                }
                $this->expandAudiences($sqlite);
                $this->createRequests($sqlite);
                $counts = $this->convertFollows();
                $this->bindCloseFriends($sqlite, $counts);
                DB::table('users')->where('visibility', '<>', 'public')->update(['visibility' => 'private']);
                $this->convertContent();
                if ($sqlite) {
                    foreach (['INSERT', 'UPDATE'] as $operation) {
                        DB::unprepared("CREATE TRIGGER users_binary_visibility_{$operation} BEFORE {$operation} ON users WHEN NEW.visibility NOT IN ('public', 'private') BEGIN SELECT RAISE(ABORT, 'Profile visibility must be public or private'); END");
                    }
                } else {
                    DB::statement("ALTER TABLE users ADD CONSTRAINT users_binary_visibility CHECK (visibility IN ('public', 'private'))");
                }
                Schema::table('notifications', function (Blueprint $table): void {
                    $table->foreignId('follow_request_id')->nullable()->index()->constrained()->nullOnDelete();
                    $table->foreignId('follow_id')->nullable()->index()->constrained('follows')->nullOnDelete();
                });
                if ($sqlite && DB::select('PRAGMA foreign_key_check') !== []) {
                    throw new RuntimeException('Foreign key verification failed after privacy conversion.');
                }
                Log::notice('Profile privacy conversion completed', $counts);
            });
        } finally {
            if ($sqlite) {
                DB::statement('PRAGMA legacy_alter_table = OFF');
                Schema::enableForeignKeyConstraints();
            }
        }
    }

    private function expandAudiences(bool $sqlite): void
    {
        foreach ($this->audienceTables as $table) {
            $column = $table === 'review_publications' ? 'history_visibility' : 'visibility';
            if ($sqlite) {
                $sql = DB::table('sqlite_master')->where('type', 'table')->where('name', $table)->value('sql');
                $next = str_replace("'public', 'friends', 'close_friends', 'private'", "'public', 'followers', 'friends', 'close_friends', 'private'", $sql);
                if ($next === $sql) {
                    throw new RuntimeException('Unrecognized audience CHECK on '.$table);
                }
                $this->rebuild($table, $next);
            } else {
                $constraints = DB::select('SELECT conname, pg_get_constraintdef(oid) AS definition FROM pg_constraint WHERE conrelid = ?::regclass AND contype = ?', [$table, 'c']);
                foreach ($constraints as $constraint) {
                    if (str_contains($constraint->definition, $column)) {
                        $name = str_replace('"', '""', $constraint->conname);
                        DB::statement('ALTER TABLE '.$table.' DROP CONSTRAINT "'.$name.'"');
                    }
                }
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$column}_check CHECK ({$column} IN ('public', 'followers', 'friends', 'close_friends', 'private'))");
            }
        }
    }

    private function createRequests(bool $sqlite): void
    {
        Schema::create('follow_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('target_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['requester_id', 'target_id']);
            $table->index(['target_id', 'created_at', 'id']);
        });
        if ($sqlite) {
            foreach (['INSERT', 'UPDATE'] as $operation) {
                DB::unprepared("CREATE TRIGGER follow_requests_not_self_{$operation} BEFORE {$operation} ON follow_requests WHEN NEW.requester_id = NEW.target_id BEGIN SELECT RAISE(ABORT, 'Cannot request self'); END");
            }
        } else {
            DB::statement('ALTER TABLE follow_requests ADD CONSTRAINT follow_requests_not_self CHECK (requester_id <> target_id)');
        }
    }

    private function convertFollows(): array
    {
        $query = DB::table('follows as legacy')->join('users as target', 'target.id', '=', 'legacy.following_id')
            ->select('legacy.*')->where(function ($denied): void {
                $denied->where('target.visibility', 'private')
                    ->orWhere(function ($restricted): void {
                        $restricted->whereIn('target.visibility', ['friends', 'close_friends'])
                            ->whereNotExists(fn ($members) => $members->selectRaw('1')->from('close_friend_memberships as prior_close')
                                ->whereColumn('prior_close.owner_id', 'legacy.following_id')->whereColumn('prior_close.member_id', 'legacy.follower_id')->whereNotNull('prior_close.accepted_at'))
                            ->where(function ($notMutual): void {
                                $notMutual->where('target.visibility', 'close_friends')
                                    ->orWhereNotExists(fn ($follows) => $follows->selectRaw('1')->from('follows as reciprocal')
                                        ->whereColumn('reciprocal.follower_id', 'legacy.following_id')->whereColumn('reciprocal.following_id', 'legacy.follower_id'));
                            });
                    });
            });
        $moved = 0;
        $query->orderBy('legacy.id')->chunkById(200, function ($rows) use (&$moved): void {
            foreach ($rows as $row) {
                DB::table('follow_requests')->insert(['requester_id' => $row->follower_id, 'target_id' => $row->following_id, 'created_at' => $row->created_at, 'updated_at' => $row->updated_at]);
                $moved++;
            }
        }, 'legacy.id', 'id');
        DB::table('follows')->whereExists(fn ($requests) => $requests->selectRaw('1')->from('follow_requests')->whereColumn('requester_id', 'follows.follower_id')->whereColumn('target_id', 'follows.following_id'))->delete();

        return ['follows_moved_to_requests' => $moved];
    }

    private function bindCloseFriends(bool $sqlite, array &$counts): void
    {
        $before = DB::table('close_friend_memberships')->count();
        $closed = DB::table('close_friend_memberships')->whereNull('accepted_at')->orWhereNotExists(fn ($follows) => $follows->selectRaw('1')->from('follows')->whereColumn('follower_id', 'close_friend_memberships.member_id')->whereColumn('following_id', 'close_friend_memberships.owner_id'));
        DB::table('notifications')->whereIn('close_friend_membership_id', (clone $closed)->select('id'))->update(['close_friend_membership_id' => null]);
        $closed->delete();
        $counts['close_memberships_retained'] = DB::table('close_friend_memberships')->count();
        $counts['close_memberships_closed'] = $before - $counts['close_memberships_retained'];
        DB::statement('CREATE UNIQUE INDEX follows_identity_unique ON follows (id, follower_id, following_id)');
        DB::statement('ALTER TABLE close_friend_memberships ADD COLUMN follow_id BIGINT REFERENCES follows(id) ON DELETE CASCADE');
        DB::statement('UPDATE close_friend_memberships SET follow_id = (SELECT id FROM follows WHERE follower_id = close_friend_memberships.member_id AND following_id = close_friend_memberships.owner_id)');
        if ($sqlite) {
            $sql = 'CREATE TABLE close_friend_memberships (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                owner_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                member_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                follow_id BIGINT NOT NULL UNIQUE REFERENCES follows(id) ON DELETE CASCADE,
                accepted_at TIMESTAMP NOT NULL, created_at TIMESTAMP, updated_at TIMESTAMP,
                CHECK (owner_id <> member_id),
                FOREIGN KEY (follow_id, member_id, owner_id) REFERENCES follows(id, follower_id, following_id) ON DELETE CASCADE
            )';
            $this->rebuild('close_friend_memberships', $sql);
        } else {
            DB::statement('ALTER TABLE close_friend_memberships ALTER COLUMN follow_id SET NOT NULL');
            DB::statement('ALTER TABLE close_friend_memberships ALTER COLUMN accepted_at SET NOT NULL');
            DB::statement('ALTER TABLE close_friend_memberships ADD CONSTRAINT close_membership_follow_unique UNIQUE (follow_id)');
            DB::statement('ALTER TABLE close_friend_memberships ADD CONSTRAINT close_membership_follow_identity FOREIGN KEY (follow_id, member_id, owner_id) REFERENCES follows(id, follower_id, following_id) ON DELETE CASCADE');
        }
    }

    private function convertContent(): void
    {
        $privateUsers = fn () => DB::table('users')->where('visibility', 'private')->select('id');
        foreach (['franchise_lists', 'anime_videos'] as $table) {
            DB::table($table)->whereIn('user_id', $privateUsers())->where('visibility', 'public')->update(['visibility' => 'followers', 'is_public' => false]);
        }
        $lists = fn () => DB::table('franchise_lists')->whereIn('user_id', $privateUsers())->select('id');
        $seasons = fn () => DB::table('anime_lists')->whereIn('franchise_list_id', $lists())->select('id');
        DB::table('franchise_list_reviews')->whereIn('franchise_list_id', $lists())->where('visibility', 'public')->update(['visibility' => 'followers', 'is_public' => false]);
        DB::table('anime_list_reviews')->whereIn('anime_list_id', $seasons())->where('visibility', 'public')->update(['visibility' => 'followers', 'is_public' => false]);
        DB::table('review_publications')->where(fn ($q) => $q->whereIn('franchise_list_id', $lists())->orWhereIn('anime_list_id', $seasons()))->where('history_visibility', 'public')->update(['history_visibility' => 'followers']);
    }

    private function rebuild(string $table, string $sql): void
    {
        $sequence = DB::table('sqlite_sequence')->where('name', $table)->value('seq');
        $objects = DB::table('sqlite_master')->where('tbl_name', $table)->whereIn('type', ['index', 'trigger'])->whereNotNull('sql')->pluck('sql');
        $temporary = 'privacy_next_'.$table;
        $creation = preg_replace('/^CREATE TABLE\s+(?:"[^"]+"|\w+)/i', 'CREATE TABLE "'.$temporary.'"', $sql, 1);
        DB::statement($creation);
        $columns = array_column(DB::select('PRAGMA table_info("'.$table.'")'), 'name');
        $quoted = implode(', ', array_map(fn ($column) => '"'.$column.'"', $columns));
        DB::statement('INSERT INTO "'.$temporary.'" ('.$quoted.') SELECT '.$quoted.' FROM "'.$table.'"');
        DB::statement('DROP TABLE "'.$table.'"');
        DB::statement('ALTER TABLE "'.$temporary.'" RENAME TO "'.$table.'"');
        if ($sequence !== null) {
            $next = (int) DB::table('sqlite_sequence')->where('name', $table)->value('seq');
            DB::table('sqlite_sequence')->where('name', $table)->update(['seq' => max((int) $sequence, $next)]);
        }
        foreach ($objects as $object) {
            DB::unprepared($object);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Privacy rollback would discard requests and audiences. Use a forward migration or restore a backup.');
    }
};
