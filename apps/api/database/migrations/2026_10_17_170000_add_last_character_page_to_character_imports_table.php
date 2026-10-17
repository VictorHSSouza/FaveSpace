<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('character_imports', function (Blueprint $table) {
            $table->unsignedInteger('last_character_page')->default(0)->after('last_imported');
        });
    }

    public function down(): void
    {
        Schema::table('character_imports', function (Blueprint $table) {
            $table->dropColumn('last_character_page');
        });
    }
};
