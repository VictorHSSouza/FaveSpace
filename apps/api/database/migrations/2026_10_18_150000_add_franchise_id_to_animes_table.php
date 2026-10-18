<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('animes', function (Blueprint $table) {
            $table->unsignedBigInteger('franchise_id')->nullable()->after('source');
            $table->index('franchise_id');
        });

        // Default: each anime is its own franchise until rebuild runs.
        DB::table('animes')->whereNull('franchise_id')->update([
            'franchise_id' => DB::raw('id'),
        ]);
    }

    public function down(): void
    {
        Schema::table('animes', function (Blueprint $table) {
            $table->dropIndex(['franchise_id']);
            $table->dropColumn('franchise_id');
        });
    }
};
