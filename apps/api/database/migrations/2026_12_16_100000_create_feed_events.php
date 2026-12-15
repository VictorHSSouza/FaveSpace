<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O que sobe no feed: resenha publicada, nota dada ou mudada, conclusão e entrada de desafio.
 * Progresso, privacidade, tier e anotações não geram evento, então editar uma entrada antiga
 * não a leva ao topo. A visibilidade não fica aqui: é conferida no item de origem ao ler.
 *
 * O preenchimento usa o histórico que já existe, com as mesmas regras de App\Services\FeedEvents:
 * nota só na primeira vez ou quando muda 1 ponto ou mais; resenha nova só depois de 24 horas da
 * anterior; conclusão de temporada só antes de a franquia ser concluída.
 */
return new class extends Migration
{
    private const SCORE_STEP = 1.0;

    private const REVIEW_QUIET_HOURS = 24;

    public function up(): void
    {
        Schema::create('feed_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('franchise_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('character_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('score', 3, 1)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->nullable();
            $table->index(['occurred_at', 'id']);
            $table->index(['user_id', 'occurred_at']);
            $table->index(['subject_type', 'subject_id', 'kind']);
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::dropIfExists('feed_events');
    }

    private function backfill(): void
    {
        $now = now();
        $rows = [];
        $push = function (array $row) use (&$rows, $now): void {
            $rows[] = $row + ['franchise_id' => null, 'character_id' => null, 'score' => null, 'created_at' => $now];
            if (count($rows) >= 500) {
                DB::table('feed_events')->insert($rows);
                $rows = [];
            }
        };

        // Conclusões de franquia.
        foreach (DB::table('franchise_lists')->whereNotNull('completed_at')->orderBy('id')->cursor() as $list) {
            $push(['user_id' => $list->user_id, 'kind' => 'completed', 'subject_type' => 'franchise', 'subject_id' => $list->id, 'franchise_id' => $list->franchise_id, 'occurred_at' => $list->completed_at]);
        }
        // Conclusões de temporada antes da franquia (as marcadas junto com ela não contam).
        $seasons = DB::table('anime_lists')->join('franchise_lists', 'franchise_lists.id', '=', 'anime_lists.franchise_list_id')
            ->whereNotNull('anime_lists.completed_at')
            ->where(fn ($query) => $query->whereNull('franchise_lists.completed_at')->orWhereColumn('anime_lists.completed_at', '<', 'franchise_lists.completed_at'))
            ->orderBy('anime_lists.id')
            ->select('anime_lists.id', 'anime_lists.completed_at', 'franchise_lists.user_id', 'franchise_lists.franchise_id');
        foreach ($seasons->cursor() as $season) {
            $push(['user_id' => $season->user_id, 'kind' => 'completed', 'subject_type' => 'season', 'subject_id' => $season->id, 'franchise_id' => $season->franchise_id, 'occurred_at' => $season->completed_at]);
        }

        // Notas: histórico de franquia e de temporada; personagem não tem histórico, vale a nota atual.
        $this->scores($push, DB::table('franchise_list_scores')->join('franchise_lists', 'franchise_lists.id', '=', 'franchise_list_scores.franchise_list_id')
            ->select('franchise_list_scores.franchise_list_id AS subject_id', 'franchise_list_scores.score', 'franchise_list_scores.id AS row_id',
                DB::raw('COALESCE(franchise_list_scores.created_at, franchise_lists.created_at) AS occurred_at'), 'franchise_lists.user_id', 'franchise_lists.franchise_id')
            ->orderBy('franchise_list_scores.franchise_list_id'), 'franchise');
        $this->scores($push, DB::table('anime_list_scores')->join('anime_lists', 'anime_lists.id', '=', 'anime_list_scores.anime_list_id')
            ->join('franchise_lists', 'franchise_lists.id', '=', 'anime_lists.franchise_list_id')
            ->select('anime_list_scores.anime_list_id AS subject_id', 'anime_list_scores.score', 'anime_list_scores.id AS row_id',
                DB::raw('COALESCE(anime_list_scores.created_at, anime_lists.created_at) AS occurred_at'), 'franchise_lists.user_id', 'franchise_lists.franchise_id')
            ->orderBy('anime_list_scores.anime_list_id'), 'season');
        foreach (DB::table('character_lists')->whereNotNull('score')->whereNotNull('created_at')->orderBy('id')->cursor() as $entry) {
            $push(['user_id' => $entry->user_id, 'kind' => 'scored', 'subject_type' => 'character', 'subject_id' => $entry->id, 'character_id' => $entry->character_id, 'score' => $entry->score, 'occurred_at' => $entry->created_at]);
        }

        // Resenhas: uma versão nova só conta 24 horas depois da anterior que contou.
        $this->reviews($push, DB::table('franchise_list_reviews')->join('franchise_lists', 'franchise_lists.id', '=', 'franchise_list_reviews.franchise_list_id')
            ->select('franchise_list_reviews.franchise_list_id AS subject_id', 'franchise_list_reviews.created_at AS occurred_at', 'franchise_list_reviews.id AS row_id', 'franchise_lists.user_id', 'franchise_lists.franchise_id', DB::raw('NULL AS character_id'))
            ->whereNull('franchise_list_reviews.hidden_at')->whereNotNull('franchise_list_reviews.created_at')->orderBy('franchise_list_reviews.franchise_list_id'), 'franchise');
        $this->reviews($push, DB::table('anime_list_reviews')->join('anime_lists', 'anime_lists.id', '=', 'anime_list_reviews.anime_list_id')
            ->join('franchise_lists', 'franchise_lists.id', '=', 'anime_lists.franchise_list_id')
            ->select('anime_list_reviews.anime_list_id AS subject_id', 'anime_list_reviews.created_at AS occurred_at', 'anime_list_reviews.id AS row_id', 'franchise_lists.user_id', 'franchise_lists.franchise_id', DB::raw('NULL AS character_id'))
            ->whereNull('anime_list_reviews.hidden_at')->whereNotNull('anime_list_reviews.created_at')->orderBy('anime_list_reviews.anime_list_id'), 'season');
        $this->reviews($push, DB::table('character_list_reviews')->join('character_lists', 'character_lists.id', '=', 'character_list_reviews.character_list_id')
            ->select('character_list_reviews.character_list_id AS subject_id', 'character_list_reviews.created_at AS occurred_at', 'character_list_reviews.id AS row_id', 'character_lists.user_id', DB::raw('NULL AS franchise_id'), 'character_lists.character_id')
            ->whereNull('character_list_reviews.hidden_at')->whereNotNull('character_list_reviews.created_at')->orderBy('character_list_reviews.character_list_id'), 'character');

        foreach (DB::table('challenge_entries')->whereNotNull('created_at')->orderBy('id')->cursor() as $entry) {
            $push(['user_id' => $entry->user_id, 'kind' => 'challenge', 'subject_type' => 'challenge', 'subject_id' => $entry->id, 'occurred_at' => $entry->created_at]);
        }

        if ($rows !== []) {
            DB::table('feed_events')->insert($rows);
        }
    }

    private function scores(callable $push, $query, string $type): void
    {
        $last = [];
        foreach ($query->orderBy('occurred_at')->orderBy('row_id')->cursor() as $row) {
            if ($row->occurred_at === null) {
                continue;
            }
            $score = (float) $row->score;
            if (array_key_exists($row->subject_id, $last) && abs($score - $last[$row->subject_id]) < self::SCORE_STEP) {
                continue;
            }
            $last[$row->subject_id] = $score;
            $push(['user_id' => $row->user_id, 'kind' => 'scored', 'subject_type' => $type, 'subject_id' => $row->subject_id, 'franchise_id' => $row->franchise_id, 'score' => $score, 'occurred_at' => $row->occurred_at]);
        }
    }

    private function reviews(callable $push, $query, string $type): void
    {
        $last = [];
        foreach ($query->orderBy('occurred_at')->orderBy('row_id')->cursor() as $row) {
            $at = Carbon::parse($row->occurred_at);
            if (isset($last[$row->subject_id]) && $at->lt($last[$row->subject_id]->copy()->addHours(self::REVIEW_QUIET_HOURS))) {
                continue;
            }
            $last[$row->subject_id] = $at;
            $push(['user_id' => $row->user_id, 'kind' => 'reviewed', 'subject_type' => $type, 'subject_id' => $row->subject_id, 'franchise_id' => $row->franchise_id, 'character_id' => $row->character_id, 'occurred_at' => $row->occurred_at]);
        }
    }
};
