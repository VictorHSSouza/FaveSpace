<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * AniList genre IDs are derived from crc32 and can exceed signed 32-bit integer.
 * Fresh installs already create external_id as unsignedBigInteger; this upgrades existing DBs.
 */
return new class extends Migration
{
    private array $tables = ['animes', 'genres', 'characters', 'voice_actors'];

    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        // SQLite has no separate integer width; create migrations already use bigInteger.
        if ($driver === 'sqlite') {
            return;
        }

        foreach ($this->tables as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'external_id')) {
                continue;
            }

            if ($driver === 'pgsql') {
                DB::statement("ALTER TABLE {$table} ALTER COLUMN external_id TYPE bigint");

                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedBigInteger('external_id')->change();
            });
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            return;
        }

        foreach ($this->tables as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'external_id')) {
                continue;
            }

            if ($driver === 'pgsql') {
                DB::statement("ALTER TABLE {$table} ALTER COLUMN external_id TYPE integer");

                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->integer('external_id')->change();
            });
        }
    }
};
