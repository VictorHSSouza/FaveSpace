<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Troca de nome de usuário (App\Services\Usernames): `username_changed_at` guarda a última troca,
 * e `username_holds`, os nomes deixados, que ficam reservados para o dono por um tempo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('username_changed_at')->nullable();
        });
        Schema::create('username_holds', function (Blueprint $table): void {
            $table->id();
            $table->string('username')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('held_until');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('username_holds');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('username_changed_at');
        });
    }
};
