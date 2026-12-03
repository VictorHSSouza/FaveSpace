<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Link público de uma tier list: a pessoa publica uma imagem (gerada no site) e recebe um
 * endereço com token que qualquer um abre, com prévia em redes sociais. Um por categoria.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tier_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('category', 20);
            $table->string('token', 32)->unique();
            $table->string('image_path');
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tier_shares');
    }
};
