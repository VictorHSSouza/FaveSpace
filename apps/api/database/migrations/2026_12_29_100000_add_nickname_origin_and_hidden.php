<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Apelidos editados pela equipe. `origin` diz de onde veio (`provider`, da importação, ou `staff`);
 * tirar um apelido da importação só o esconde (`hidden_at`), para a próxima importação não trazê-lo
 * de volta. Repetidos no mesmo personagem (mesma grafia, sem diferença de maiúsculas) viram um só.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('character_nicknames', function (Blueprint $table): void {
            $table->string('origin', 10)->default('provider');
            $table->timestamp('hidden_at')->nullable();
        });

        DB::table('character_nicknames')->whereNotIn('id', DB::table('character_nicknames')
            ->selectRaw('MIN(id)')->groupBy('character_id', DB::raw('LOWER(nickname)')))->delete();
    }

    public function down(): void
    {
        DB::table('character_nicknames')->where('origin', 'staff')->delete();
        Schema::table('character_nicknames', function (Blueprint $table): void {
            $table->dropColumn(['origin', 'hidden_at']);
        });
    }
};
