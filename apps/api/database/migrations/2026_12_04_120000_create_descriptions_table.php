<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Descrições de animes e personagens por idioma: o texto do provedor e, depois, os do FaveSpace,
 * da comunidade e da tradução automática. Cada item tem no máximo uma descrição aprovada por idioma.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('descriptions', function (Blueprint $table) {
            $table->id();
            $table->string('describable_type', 20);
            $table->unsignedBigInteger('describable_id');
            $table->string('language', 10);
            $table->text('text');
            $table->string('origin', 20);
            $table->string('provider', 20)->nullable();
            $table->string('source_credit', 120)->nullable();
            $table->boolean('has_spoilers')->default(false);
            $table->string('status', 20)->default('approved');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['describable_type', 'describable_id', 'language', 'status']);
        });

        DB::statement("CREATE UNIQUE INDEX descriptions_one_approved_per_language ON descriptions (describable_type, describable_id, language) WHERE status = 'approved'");
    }

    public function down(): void
    {
        if (DB::table('descriptions')->where('origin', '<>', 'provider')->exists()) {
            throw new RuntimeException('Descriptions rollback would discard texts written for FaveSpace. Use a forward migration or restore a backup.');
        }

        Schema::dropIfExists('descriptions');
    }
};
