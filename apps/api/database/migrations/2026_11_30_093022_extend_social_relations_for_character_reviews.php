<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        $sqlite = DB::getDriverName() === 'sqlite';
        if ($sqlite) {
            DB::statement('PRAGMA foreign_keys=OFF');
            DB::statement('PRAGMA legacy_alter_table=ON');
        }
        try {
            DB::transaction(function () use ($sqlite) {
                if (! $sqlite) {
                    DB::statement('LOCK TABLE review_publications,review_comments,review_interactions,content_reports,notifications IN ACCESS EXCLUSIVE MODE');
                }
                DB::statement('ALTER TABLE review_publications ADD COLUMN character_list_id BIGINT REFERENCES character_lists(id) ON DELETE CASCADE');
                DB::statement('CREATE UNIQUE INDEX publications_character_list_unique ON review_publications(character_list_id)');
                DB::statement('ALTER TABLE review_publications ADD COLUMN current_character_review_id BIGINT REFERENCES character_list_reviews(id) ON DELETE SET NULL');
                foreach (['review_comments', 'review_interactions', 'content_reports', 'notifications'] as $table) {
                    $delete = in_array($table, ['content_reports', 'notifications'], true) ? 'SET NULL' : 'CASCADE';
                    DB::statement("ALTER TABLE {$table} ADD COLUMN character_list_review_id BIGINT REFERENCES character_list_reviews(id) ON DELETE {$delete}");
                    DB::statement("CREATE INDEX {$table}_character_review ON {$table}(character_list_review_id)");
                }
                foreach (['review_publications', 'review_comments', 'review_interactions', 'content_reports'] as $table) {
                    $this->adapt($table, $sqlite);
                }
                DB::statement('CREATE UNIQUE INDEX interactions_character_user_kind ON review_interactions(character_list_review_id,user_id,kind)');
                if ($sqlite) {
                    foreach (['INSERT', 'UPDATE'] as $op) {
                        DB::unprepared("CREATE TRIGGER character_review_publication_{$op} BEFORE {$op} ON character_list_reviews WHEN NOT EXISTS(SELECT 1 FROM review_publications WHERE id=NEW.review_publication_id AND character_list_id=NEW.character_list_id) BEGIN SELECT RAISE(ABORT,'Review publication must match character list'); END");
                        DB::unprepared("CREATE TRIGGER character_current_publication_{$op} BEFORE {$op} ON review_publications WHEN NEW.current_character_review_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM character_list_reviews WHERE id=NEW.current_character_review_id AND review_publication_id=NEW.id) BEGIN SELECT RAISE(ABORT,'Current version must belong to publication'); END");
                    }
                    if (DB::select('PRAGMA foreign_key_check') !== []) {
                        throw new RuntimeException('Character social conversion failed foreign-key validation.');
                    }
                } else {
                    DB::statement('ALTER TABLE review_publications ADD CONSTRAINT publications_character_identity UNIQUE(id,character_list_id)');
                    DB::statement('ALTER TABLE character_list_reviews ADD CONSTRAINT character_review_publication_fk FOREIGN KEY(review_publication_id,character_list_id) REFERENCES review_publications(id,character_list_id) ON DELETE CASCADE');
                    DB::unprepared("CREATE FUNCTION validate_character_current() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF NEW.current_character_review_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM character_list_reviews WHERE id=NEW.current_character_review_id AND review_publication_id=NEW.id) THEN RAISE EXCEPTION 'Current version must belong to publication'; END IF; RETURN NEW; END; \$\$");
                    DB::unprepared('CREATE TRIGGER character_current_publication BEFORE INSERT OR UPDATE ON review_publications FOR EACH ROW EXECUTE FUNCTION validate_character_current()');
                }
            });
        } finally {
            if ($sqlite) {
                DB::statement('PRAGMA legacy_alter_table=OFF');
                DB::statement('PRAGMA foreign_keys=ON');
            }
        }
    }

    private function expression(string $table, string $old): string
    {
        if (str_contains($old, 'original_target_type')) {
            return str_replace("'anime_review'", "'anime_review', 'character_review'", $old);
        }
        if ($table === 'review_publications' && str_contains($old, 'franchise_list_id')) {
            return '(CASE WHEN franchise_list_id IS NOT NULL THEN 1 ELSE 0 END + CASE WHEN anime_list_id IS NOT NULL THEN 1 ELSE 0 END + CASE WHEN character_list_id IS NOT NULL THEN 1 ELSE 0 END)=1 AND (franchise_list_id IS NOT NULL OR current_franchise_review_id IS NULL) AND (anime_list_id IS NOT NULL OR current_anime_review_id IS NULL) AND (character_list_id IS NOT NULL OR current_character_review_id IS NULL)';
        }
        if (str_contains($old, 'franchise_list_review_id')) {
            $sum = 'CASE WHEN franchise_list_review_id IS NOT NULL THEN 1 ELSE 0 END + CASE WHEN anime_list_review_id IS NOT NULL THEN 1 ELSE 0 END + CASE WHEN character_list_review_id IS NOT NULL THEN 1 ELSE 0 END';
            if ($table !== 'review_comments') {
                $sum .= ' + CASE WHEN review_comment_id IS NOT NULL THEN 1 ELSE 0 END';
            }

            return '('.$sum.')'.($table === 'content_reports' ? '<=1' : '=1');
        }

        return $old;
    }

    private function adapt(string $table, bool $sqlite): void
    {
        if (! $sqlite) {
            foreach (DB::select("SELECT conname,pg_get_constraintdef(oid) AS definition FROM pg_constraint WHERE conrelid=?::regclass AND contype='c'", [$table]) as $constraint) {
                $old = $constraint->definition;
                $new = $this->replaceChecks($table, $old);
                if ($new !== $old) {
                    $name = str_replace('"', '""', $constraint->conname);
                    DB::statement("ALTER TABLE {$table} DROP CONSTRAINT \"{$name}\"");
                    DB::statement("ALTER TABLE {$table} ADD CONSTRAINT \"{$name}\" {$new}");
                }
            }

            return;
        }
        $sql = DB::table('sqlite_master')->where('type', 'table')->where('name', $table)->value('sql');
        $new = $this->replaceChecks($table, $sql);
        $temporary = 'character_next_'.$table;
        $objects = DB::table('sqlite_master')->where('tbl_name', $table)->whereIn('type', ['index', 'trigger'])->whereNotNull('sql')->pluck('sql');
        $sequence = DB::table('sqlite_sequence')->where('name', $table)->value('seq');
        DB::statement(preg_replace('/^CREATE TABLE\s+(?:"[^"]+"|\w+)/i', 'CREATE TABLE "'.$temporary.'"', $new, 1));
        $columns = implode(',', array_map(fn ($c) => '"'.$c->name.'"', DB::select('PRAGMA table_info("'.$table.'")')));
        DB::statement("INSERT INTO \"{$temporary}\" ({$columns}) SELECT {$columns} FROM \"{$table}\"");
        DB::statement('DROP TABLE "'.$table.'"');
        DB::statement('ALTER TABLE "'.$temporary.'" RENAME TO "'.$table.'"');
        if ($sequence !== null) {
            $max = (int) DB::table('sqlite_sequence')->where('name', $table)->value('seq');
            DB::table('sqlite_sequence')->where('name', $table)->update(['seq' => max((int) $sequence, $max)]);
        }
        foreach ($objects as $object) {
            DB::unprepared($object);
        }
    }

    private function replaceChecks(string $table, string $sql): string
    {
        $offset = 0;
        while (preg_match('/\bCHECK\s*\(/i', $sql, $match, PREG_OFFSET_CAPTURE, $offset)) {
            $start = $match[0][1] + strlen($match[0][0]);
            $end = $start;
            $depth = 1;
            while ($depth > 0 && $end < strlen($sql)) {
                if ($sql[$end] === '(') {
                    $depth++;
                } elseif ($sql[$end] === ')') {
                    $depth--;
                }$end++;
            }
            $old = substr($sql, $start, $end - $start - 1);
            $new = $this->expression($table, $old);
            $sql = substr_replace($sql, $new, $start, $end - $start - 1);
            $offset = $start + strlen($new) + 1;
        }

        return $sql;
    }

    public function down(): void
    {
        throw new RuntimeException('Character social rollback would discard reviews and interactions. Use a forward migration or restore a backup.');
    }
};
