<?php

use App\Models\Franchise;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Listagem de franquias: a marca de quem aparece no catálogo (tem anime e nenhum adulto ou hentai),
 * antes calculada para as 14 mil franquias a cada página, o índice na ordem padrão da lista e, no
 * PostgreSQL, os índices da busca por pedaço do título.
 */
return new class extends Migration
{
    private const SEARCH = ['franchises' => ['title', 'title_english'], 'animes' => ['title', 'title_english', 'title_japanese']];

    public function up(): void
    {
        Schema::table('franchises', function (Blueprint $table): void {
            $table->boolean('listed')->default(false);
        });
        Franchise::refreshListed();

        // A ordem por título testa o nulo antes; no PostgreSQL o índice guarda essa expressão.
        DB::getDriverName() === 'pgsql'
            ? DB::statement('CREATE INDEX franchises_listing ON franchises (source, listed, (title IS NULL), title, id)')
            : Schema::table('franchises', fn (Blueprint $table) => $table->index(['source', 'listed', 'title', 'id'], 'franchises_listing'));

        if (DB::getDriverName() === 'pgsql') {
            // pg_trgm vem da migration dos personagens; o schema dela pode ser outro (testes).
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
                    DB::statement("DROP INDEX IF EXISTS {$table}_{$column}_search");
                }
            }
        }
        Schema::table('franchises', function (Blueprint $table): void {
            $table->dropIndex('franchises_listing');
            $table->dropColumn('listed');
        });
    }
};
