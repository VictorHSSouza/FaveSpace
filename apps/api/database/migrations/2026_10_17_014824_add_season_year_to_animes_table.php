<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('animes', function (Blueprint $table) {
            $table->integer('popularity')->nullable()->after('score');
            $table->string('season')->nullable()->after('synopsis');
            $table->unsignedSmallInteger('season_year')->nullable()->after('season');
            $table->date('start_date')->nullable()->after('season_year');
            $table->date('end_date')->nullable()->after('start_date');
            $table->boolean('is_adult')->default(false)->after('end_date');

            $table->index('season');
            $table->index('season_year');
        });
    }

    public function down(): void
    {
        Schema::table('animes', function (Blueprint $table) {
            $table->dropIndex(['season']);
            $table->dropIndex(['season_year']);
            $table->dropColumn([
                'popularity',
                'season',
                'season_year',
                'start_date',
                'end_date',
                'is_adult',
            ]);
        });
    }
};
