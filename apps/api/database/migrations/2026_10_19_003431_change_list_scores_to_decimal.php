<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE anime_lists ALTER COLUMN score TYPE DECIMAL(3,1) USING score::decimal(3,1)');
            DB::statement('ALTER TABLE franchise_lists ALTER COLUMN score TYPE DECIMAL(3,1) USING score::decimal(3,1)');
            DB::statement('ALTER TABLE anime_list_scores ALTER COLUMN score TYPE DECIMAL(3,1) USING score::decimal(3,1)');
            DB::statement('ALTER TABLE franchise_list_scores ALTER COLUMN score TYPE DECIMAL(3,1) USING score::decimal(3,1)');

            return;
        }

        Schema::table('anime_lists', function (Blueprint $table) {
            $table->decimal('score', 3, 1)->nullable()->change();
        });

        Schema::table('franchise_lists', function (Blueprint $table) {
            $table->decimal('score', 3, 1)->nullable()->change();
        });

        Schema::table('anime_list_scores', function (Blueprint $table) {
            $table->decimal('score', 3, 1)->change();
        });

        Schema::table('franchise_list_scores', function (Blueprint $table) {
            $table->decimal('score', 3, 1)->change();
        });
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE anime_lists ALTER COLUMN score TYPE INTEGER USING ROUND(score)::integer');
            DB::statement('ALTER TABLE franchise_lists ALTER COLUMN score TYPE SMALLINT USING ROUND(score)::smallint');
            DB::statement('ALTER TABLE anime_list_scores ALTER COLUMN score TYPE SMALLINT USING ROUND(score)::smallint');
            DB::statement('ALTER TABLE franchise_list_scores ALTER COLUMN score TYPE SMALLINT USING ROUND(score)::smallint');

            return;
        }

        Schema::table('anime_lists', function (Blueprint $table) {
            $table->integer('score')->nullable()->change();
        });

        Schema::table('franchise_lists', function (Blueprint $table) {
            $table->unsignedTinyInteger('score')->nullable()->change();
        });

        Schema::table('anime_list_scores', function (Blueprint $table) {
            $table->unsignedTinyInteger('score')->change();
        });

        Schema::table('franchise_list_scores', function (Blueprint $table) {
            $table->unsignedTinyInteger('score')->change();
        });
    }
};
