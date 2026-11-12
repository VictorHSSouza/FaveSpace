<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $id = DB::getDriverName() === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGSERIAL PRIMARY KEY';
        DB::statement("CREATE TABLE review_publications (
            id {$id},
            franchise_list_id BIGINT UNIQUE REFERENCES franchise_lists(id) ON DELETE CASCADE,
            anime_list_id BIGINT UNIQUE REFERENCES anime_lists(id) ON DELETE CASCADE,
            current_franchise_review_id BIGINT REFERENCES franchise_list_reviews(id) ON DELETE SET NULL,
            current_anime_review_id BIGINT REFERENCES anime_list_reviews(id) ON DELETE SET NULL,
            history_visibility VARCHAR(20) NOT NULL DEFAULT 'public' CHECK (history_visibility IN ('public', 'friends', 'close_friends', 'private')),
            created_at TIMESTAMP, updated_at TIMESTAMP,
            CHECK ((franchise_list_id IS NOT NULL AND anime_list_id IS NULL AND current_anime_review_id IS NULL)
                OR (anime_list_id IS NOT NULL AND franchise_list_id IS NULL AND current_franchise_review_id IS NULL))
        )");
        foreach (['franchise', 'anime'] as $kind) {
            $table = $kind.'_list_reviews';
            $lists = $kind.'_lists';
            $fk = $kind.'_list_id';
            DB::statement("ALTER TABLE {$table} ADD COLUMN review_publication_id BIGINT REFERENCES review_publications(id) ON DELETE CASCADE");
            DB::statement("ALTER TABLE {$table} ADD COLUMN version_number INTEGER NOT NULL DEFAULT 1 CHECK (version_number > 0)");
            DB::table($lists)->orderBy('id')->chunkById(200, function ($rows) use ($table, $fk, $kind): void {
                foreach ($rows as $row) {
                    $publication = DB::table('review_publications')->insertGetId([
                        $fk => $row->id, 'history_visibility' => 'public', 'created_at' => $row->created_at, 'updated_at' => $row->updated_at,
                    ]);
                    $number = 0;
                    $current = null;
                    foreach (DB::table($table)->where($fk, $row->id)->orderBy('created_at')->orderBy('id')->cursor() as $review) {
                        DB::table($table)->where('id', $review->id)->update(['review_publication_id' => $publication, 'version_number' => ++$number]);
                        $current = $review->id;
                    }
                    DB::table('review_publications')->where('id', $publication)->update(['current_'.$kind.'_review_id' => $current]);
                }
            });
            DB::statement("CREATE UNIQUE INDEX {$table}_publication_version_unique ON {$table} (review_publication_id, version_number)");
            if (DB::getDriverName() === 'sqlite') {
                foreach (['INSERT', 'UPDATE'] as $operation) {
                    DB::unprepared("CREATE TRIGGER {$table}_publication_required_{$operation} BEFORE {$operation} ON {$table} WHEN NEW.review_publication_id IS NULL OR NOT EXISTS (SELECT 1 FROM review_publications WHERE id = NEW.review_publication_id AND {$fk} = NEW.{$fk}) BEGIN SELECT RAISE(ABORT, 'Review publication must match its list'); END");
                }
            } else {
                DB::statement("ALTER TABLE {$table} ALTER COLUMN review_publication_id SET NOT NULL");
                DB::statement("ALTER TABLE review_publications ADD CONSTRAINT publications_{$kind}_identity UNIQUE (id, {$fk})");
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_publication_target_fk FOREIGN KEY (review_publication_id, {$fk}) REFERENCES review_publications (id, {$fk}) ON DELETE CASCADE");
            }
        }
        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $operation) {
                DB::unprepared("CREATE TRIGGER publication_current_matches_{$operation} BEFORE {$operation} ON review_publications
                    WHEN (NEW.current_franchise_review_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM franchise_list_reviews WHERE id = NEW.current_franchise_review_id AND review_publication_id = NEW.id))
                        OR (NEW.current_anime_review_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM anime_list_reviews WHERE id = NEW.current_anime_review_id AND review_publication_id = NEW.id))
                    BEGIN SELECT RAISE(ABORT, 'Current version must belong to publication'); END");
            }
        } else {
            DB::unprepared('CREATE FUNCTION validate_publication_current() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF (NEW.current_franchise_review_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM franchise_list_reviews WHERE id = NEW.current_franchise_review_id AND review_publication_id = NEW.id))
                        OR (NEW.current_anime_review_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM anime_list_reviews WHERE id = NEW.current_anime_review_id AND review_publication_id = NEW.id)) THEN
                        RAISE EXCEPTION \'Current version must belong to publication\';
                    END IF;
                    RETURN NEW;
                END; $$');
            DB::unprepared('CREATE TRIGGER publication_current_matches BEFORE INSERT OR UPDATE ON review_publications FOR EACH ROW EXECUTE FUNCTION validate_publication_current()');
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Review version rollback would discard publication and history settings. Use a forward migration or restore a backup.');
    }
};
