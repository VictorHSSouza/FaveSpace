<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('onboarded_at')->nullable();
        });
        // Quem já tem conta não passa pelo primeiro acesso.
        DB::table('users')->update(['onboarded_at' => DB::raw('created_at')]);
        DB::table('users')->whereNull('onboarded_at')->update(['onboarded_at' => now()]);

        // "Não tenho interesse" no Explorar.
        Schema::create('discover_dismissals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('franchise_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'franchise_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discover_dismissals');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('onboarded_at');
        });
    }
};
