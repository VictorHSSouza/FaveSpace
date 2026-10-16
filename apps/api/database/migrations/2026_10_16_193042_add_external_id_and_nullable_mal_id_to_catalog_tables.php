<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Upgrades existing databases created before external_id existed.
 * Fresh installs already get the final schema from the create_* migrations.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('animes', 'external_id')) {
            Schema::table('animes', function (Blueprint $table) {
                $table->unsignedBigInteger('external_id')->nullable()->after('id');
            });

            foreach (DB::table('animes')->get() as $anime) {
                DB::table('animes')->where('id', $anime->id)->update([
                    'external_id' => $anime->mal_id,
                ]);
            }

            Schema::table('animes', function (Blueprint $table) {
                $table->dropUnique(['mal_id']);
            });

            Schema::table('animes', function (Blueprint $table) {
                $table->dropColumn('mal_id');
            });

            Schema::table('animes', function (Blueprint $table) {
                $table->integer('mal_id')->nullable()->after('external_id');
                $table->unique(['source', 'external_id']);
                $table->index('source');
                $table->index('mal_id');
            });

            foreach (DB::table('animes')->get() as $anime) {
                DB::table('animes')->where('id', $anime->id)->update([
                    'mal_id' => $anime->external_id,
                ]);
            }
        }

        $this->upgradeCatalogTable('characters');
        $this->upgradeCatalogTable('voice_actors');
        $this->upgradeCatalogTable('genres');
    }

    private function upgradeCatalogTable(string $tableName): void
    {
        if (Schema::hasColumn($tableName, 'external_id')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) {
            $table->unsignedBigInteger('external_id')->nullable()->after('id');
            $table->string('source')->nullable()->after('mal_id');
        });

        foreach (DB::table($tableName)->get() as $row) {
            DB::table($tableName)->where('id', $row->id)->update([
                'external_id' => $row->mal_id,
                'source' => 'jikan',
            ]);
        }

        Schema::table($tableName, function (Blueprint $table) {
            $table->dropUnique(['mal_id']);
        });

        Schema::table($tableName, function (Blueprint $table) {
            $table->dropColumn('mal_id');
        });

        Schema::table($tableName, function (Blueprint $table) use ($tableName) {
            $table->integer('mal_id')->nullable()->after('external_id');
            $table->unique(['source', 'external_id']);
            $table->index('source');
            $table->index('mal_id');

            if ($tableName === 'genres') {
                $table->dropUnique(['name']);
                $table->dropUnique(['slug']);
                $table->unique(['source', 'name']);
                $table->unique(['source', 'slug']);
            }
        });

        foreach (DB::table($tableName)->get() as $row) {
            DB::table($tableName)->where('id', $row->id)->update([
                'mal_id' => $row->external_id,
            ]);
        }
    }

    public function down(): void
    {
        // Irreversible safely for mixed fresh/upgraded installs.
    }
};
