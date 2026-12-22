<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Personagens também podem ser favoritados: o alvo passa a ser um de quatro. */
return new class extends Migration
{
    private const TARGETS = ['anime_id' => 'animes', 'franchise_id' => 'franchises', 'franchise_list_id' => 'franchise_lists'];

    public function up(): void
    {
        $this->change([...self::TARGETS, 'character_id' => 'characters']);
    }

    public function down(): void
    {
        if (DB::table('catalog_favorites')->whereNotNull('character_id')->exists()) {
            throw new LogicException('Rollback would discard character favorites. Remove or export these records explicitly before rolling back.');
        }
        $this->change(self::TARGETS);
    }

    /** @param array<string, string> $targets coluna => tabela */
    private function change(array $targets): void
    {
        DB::transaction(function () use ($targets): void {
            $check = implode(' + ', array_map(fn (string $column): string => "CASE WHEN {$column} IS NOT NULL THEN 1 ELSE 0 END", array_keys($targets)));
            DB::getDriverName() === 'pgsql' ? $this->alter($targets, $check) : $this->rebuild($targets, $check);
        });
    }

    private function alter(array $targets, string $check): void
    {
        DB::statement('ALTER TABLE catalog_favorites DROP CONSTRAINT catalog_favorites_one_target');
        if (isset($targets['character_id'])) {
            DB::statement('ALTER TABLE catalog_favorites ADD COLUMN character_id BIGINT NULL REFERENCES characters(id) ON DELETE CASCADE');
            DB::statement('ALTER TABLE catalog_favorites ADD CONSTRAINT catalog_favorites_character_id_user_id_key UNIQUE (character_id, user_id)');
        } else {
            DB::statement('ALTER TABLE catalog_favorites DROP COLUMN character_id');
        }
        DB::statement("ALTER TABLE catalog_favorites ADD CONSTRAINT catalog_favorites_one_target CHECK (({$check}) = 1)");
    }

    /** O SQLite não troca CHECK: refaz a tabela com os mesmos dados. Nenhuma outra aponta para ela. */
    private function rebuild(array $targets, string $check): void
    {
        $columns = implode(",\n", array_map(fn (string $column, string $table): string => "{$column} BIGINT NULL REFERENCES {$table}(id) ON DELETE CASCADE", array_keys($targets), $targets));
        $unique = implode(', ', array_map(fn (string $column): string => "UNIQUE ({$column}, user_id)", array_keys($targets)));
        DB::statement("CREATE TABLE catalog_favorites_next (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            {$columns},
            folder_id BIGINT NULL REFERENCES favorite_folders(id) ON DELETE SET NULL,
            created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
            CONSTRAINT catalog_favorites_one_target CHECK (({$check}) = 1),
            CONSTRAINT folders_only_for_lists CHECK (folder_id IS NULL OR franchise_list_id IS NOT NULL),
            {$unique}
        )");
        $kept = 'id, user_id, anime_id, franchise_id, franchise_list_id, folder_id, created_at, updated_at';
        DB::statement("INSERT INTO catalog_favorites_next ({$kept}) SELECT {$kept} FROM catalog_favorites");
        DB::statement('DROP TABLE catalog_favorites');
        DB::statement('ALTER TABLE catalog_favorites_next RENAME TO catalog_favorites');
        DB::statement('CREATE INDEX catalog_favorites_user_created ON catalog_favorites(user_id, created_at, id)');
        DB::statement('CREATE INDEX catalog_favorites_user_folder ON catalog_favorites(user_id, folder_id)');
    }
};
