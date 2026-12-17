<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Animes cujas resenhas a pessoa não quer ler sem pedir (por exemplo, o que ela ainda vai assistir). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hidden_review_franchises', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('franchise_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'franchise_id']);
            $table->index('franchise_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hidden_review_franchises');
    }
};
