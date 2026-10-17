<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anime_imports', function (Blueprint $table) {
            $table->string('cursor_phase')->default('year')->after('cursor_year');
            $table->string('cursor_status')->nullable()->after('cursor_phase');
        });
    }

    public function down(): void
    {
        Schema::table('anime_imports', function (Blueprint $table) {
            $table->dropColumn(['cursor_phase', 'cursor_status']);
        });
    }
};
