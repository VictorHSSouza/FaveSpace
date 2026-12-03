<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Datas de início e de conclusão na biblioteca, para a retrospectiva do ano. O que já estava
 * concluído recebe a data da última atualização, e o que já foi começado, a data de criação.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('franchise_lists', function (Blueprint $table) {
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->index(['user_id', 'completed_at']);
        });
        Schema::table('anime_lists', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable();
        });

        $statuses = DB::table('anime_list_status')->pluck('id', 'status');
        if ($completed = $statuses->get('Completed')) {
            DB::table('franchise_lists')->where('status_id', $completed)->update(['completed_at' => DB::raw('updated_at')]);
            DB::table('anime_lists')->where('status_id', $completed)->update(['completed_at' => DB::raw('updated_at')]);
        }
        $begun = $statuses->only(['Watching', 'Completed'])->values()->all();
        if ($begun !== []) {
            DB::table('franchise_lists')->whereIn('status_id', $begun)->update(['started_at' => DB::raw('created_at')]);
        }
    }

    public function down(): void
    {
        Schema::table('franchise_lists', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'completed_at']);
            $table->dropColumn(['started_at', 'completed_at']);
        });
        Schema::table('anime_lists', function (Blueprint $table) {
            $table->dropColumn('completed_at');
        });
    }
};
