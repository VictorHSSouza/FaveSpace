<?php

use App\Services\TierService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $id = DB::getDriverName() === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGSERIAL PRIMARY KEY';
        DB::statement("CREATE TABLE tier_settings(id {$id},user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,category VARCHAR(10) NOT NULL CHECK(category IN ('franchise','anime','character')),revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),created_at TIMESTAMP,updated_at TIMESTAMP,UNIQUE(user_id,category))");
        DB::statement("CREATE TABLE personal_tiers(id {$id},tier_setting_id BIGINT NOT NULL REFERENCES tier_settings(id) ON DELETE CASCADE,name VARCHAR(50) NOT NULL,minimum_score NUMERIC(3,1) NOT NULL CHECK(minimum_score>=0 AND minimum_score<=10),rank INTEGER NOT NULL CHECK(rank>=0),created_at TIMESTAMP,updated_at TIMESTAMP)");
        DB::statement('CREATE INDEX tiers_setting_rank ON personal_tiers(tier_setting_id,rank)');
        DB::statement("CREATE TABLE character_lists(id {$id},user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,character_id BIGINT NOT NULL REFERENCES characters(id) ON DELETE CASCADE,score NUMERIC(3,1) CHECK(score>=0 AND score<=10),visibility VARCHAR(20) NOT NULL DEFAULT 'private' CHECK(visibility IN ('public','followers','friends','close_friends','private')),is_public BOOLEAN NOT NULL DEFAULT FALSE,review_updated_at TIMESTAMP,created_at TIMESTAMP,updated_at TIMESTAMP,UNIQUE(user_id,character_id))");
        DB::statement("CREATE TABLE character_list_reviews(id {$id},character_list_id BIGINT NOT NULL REFERENCES character_lists(id) ON DELETE CASCADE,review TEXT NOT NULL,visibility VARCHAR(20) NOT NULL CHECK(visibility IN ('public','followers','friends','close_friends','private')),is_public BOOLEAN NOT NULL DEFAULT FALSE,hidden_at TIMESTAMP,review_publication_id BIGINT NOT NULL REFERENCES review_publications(id) ON DELETE CASCADE,version_number INTEGER NOT NULL CHECK(version_number>0),created_at TIMESTAMP,updated_at TIMESTAMP,UNIQUE(review_publication_id,version_number))");
        DB::statement("CREATE TABLE character_quotes(id {$id},character_id BIGINT NOT NULL REFERENCES characters(id) ON DELETE CASCADE,text TEXT NOT NULL,language VARCHAR(20) NOT NULL DEFAULT 'pt-BR',is_spoiler BOOLEAN NOT NULL DEFAULT FALSE,seed_key VARCHAR(100) UNIQUE,created_at TIMESTAMP,updated_at TIMESTAMP)");
        DB::statement('CREATE INDEX quotes_character_created ON character_quotes(character_id,created_at,id)');
        foreach (['franchise_lists', 'anime_lists', 'character_lists'] as $table) {
            DB::statement("ALTER TABLE {$table} ADD COLUMN tier_id BIGINT REFERENCES personal_tiers(id) ON DELETE SET NULL");
            DB::statement("ALTER TABLE {$table} ADD COLUMN tier_mode VARCHAR(10) NOT NULL DEFAULT 'automatic' CHECK(tier_mode IN ('automatic','manual'))");
            DB::statement("ALTER TABLE {$table} ADD COLUMN tier_position BIGINT NOT NULL DEFAULT 0 CHECK(tier_position>=0)");
            DB::statement("CREATE INDEX {$table}_tier_order ON {$table}(tier_id,tier_position,id)");
        }
        DB::table('users')->orderBy('id')->chunkById(100, function ($users) {
            foreach ($users as $user) {
                foreach (['franchise', 'anime', 'character'] as $category) {
                    TierService::ensure($user->id, $category);
                    TierService::entries($user->id, $category)->orderBy('id')->chunkById(100, function ($items) {
                        foreach ($items as $item) {
                            TierService::sync($item);
                        }
                    });
                }
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Tier and character data rollback would discard user data. Use a forward migration or restore a backup.');
    }
};
