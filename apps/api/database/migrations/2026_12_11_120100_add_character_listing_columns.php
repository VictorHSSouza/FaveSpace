<?php

use App\Models\Character;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Listagem e busca de personagens: a marca de quem só aparece em animes adultos (antes calculada para
 * o catálogo inteiro a cada página) e, no PostgreSQL, os índices da busca por pedaço do nome.
 */
return new class extends Migration
{
    private const SEARCH = ['characters' => ['name', 'name_kanji'], 'character_nicknames' => ['nickname']];

    public function up(): void
    {
        Schema::table('characters', function (Blueprint $table): void {
            $table->boolean('adult_only')->default(false);
            $table->index(['source', 'adult_only', 'name', 'id'], 'characters_listing');
        });
        Character::refreshAdultOnly();

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
            // A extensão pode estar em outro schema que o desta conexão (testes usam schemas temporários).
            $schema = DB::scalar("SELECT extnamespace::regnamespace::text FROM pg_extension WHERE extname = 'pg_trgm'");
            foreach (self::SEARCH as $table => $columns) {
                foreach ($columns as $column) {
                    DB::statement("CREATE INDEX {$table}_{$column}_search ON {$table} USING gin (LOWER({$column}) {$schema}.gin_trgm_ops)");
                }
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            foreach (self::SEARCH as $table => $columns) {
                foreach ($columns as $column) {
                    DB::statement("DROP INDEX {$table}_{$column}_search");
                }
            }
        }
        Schema::table('characters', function (Blueprint $table): void {
            $table->dropIndex('characters_listing');
            $table->dropColumn('adult_only');
        });
    }
};
