<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anime_imports', function (Blueprint $table) {
            $table->unsignedSmallInteger('cursor_year')->nullable()->after('last_page');
        });
    }

    public function down(): void
    {
        Schema::table('anime_imports', function (Blueprint $table) {
            $table->dropColumn('cursor_year');
        });
    }
};
