<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            Schema::create('favorite_folders', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('name', 100);
                $table->timestamps();
                $table->unique(['user_id', 'name']);
            });
            $id = DB::getDriverName() === 'pgsql' ? 'BIGSERIAL PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
            DB::statement("CREATE TABLE catalog_favorites (
                id {$id},
                user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                anime_id BIGINT NULL REFERENCES animes(id) ON DELETE CASCADE,
                franchise_id BIGINT NULL REFERENCES franchises(id) ON DELETE CASCADE,
                franchise_list_id BIGINT NULL REFERENCES franchise_lists(id) ON DELETE CASCADE,
                folder_id BIGINT NULL REFERENCES favorite_folders(id) ON DELETE SET NULL,
                created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
                CONSTRAINT catalog_favorites_one_target CHECK (
                    (CASE WHEN anime_id IS NOT NULL THEN 1 ELSE 0 END +
                     CASE WHEN franchise_id IS NOT NULL THEN 1 ELSE 0 END +
                     CASE WHEN franchise_list_id IS NOT NULL THEN 1 ELSE 0 END) = 1),
                CONSTRAINT folders_only_for_lists CHECK (folder_id IS NULL OR franchise_list_id IS NOT NULL),
                UNIQUE (anime_id, user_id), UNIQUE (franchise_id, user_id), UNIQUE (franchise_list_id, user_id)
            )");
            DB::statement('CREATE INDEX catalog_favorites_user_created ON catalog_favorites(user_id, created_at, id)');
            DB::statement('CREATE INDEX catalog_favorites_user_folder ON catalog_favorites(user_id, folder_id)');
        });
    }

    public function down(): void
    {
        if (DB::table('catalog_favorites')->exists() || DB::table('favorite_folders')->exists()) {
            throw new LogicException('Rollback would discard favorites or folders. Remove or export these records explicitly before rolling back.');
        }
        Schema::drop('catalog_favorites');
        Schema::drop('favorite_folders');
    }
};
