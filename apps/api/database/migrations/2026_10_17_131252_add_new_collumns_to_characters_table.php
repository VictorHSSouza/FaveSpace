<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->date('birth_date')->nullable()->after('about');
            $table->string('gender')->nullable()->after('birth_date');
            $table->string('age')->nullable()->after('gender');
            $table->string('blood_type')->nullable()->after('age');
            $table->unsignedInteger('favourites')->nullable()->after('blood_type');

            $table->index('gender');
        });
    }

    public function down(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->dropIndex(['gender']);
            $table->dropColumn([
                'favourites',
                'blood_type',
                'age',
                'gender',
                'birth_date',
            ]);
        });
    }
};
