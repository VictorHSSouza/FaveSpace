<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\WeeklySummary;
use App\Services\Recap;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Manda o resumo da semana anterior (segunda a domingo) a quem fez algo nela: concluiu, viu
 * episódios, publicou resenha, ganhou seguidor ou conquista. Cada pessoa recebe um por semana,
 * mesmo que o comando rode de novo.
 */
class SendWeeklySummaries extends Command
{
    protected $signature = 'summary:weekly
        {--dry-run : Só lista quem receberia, sem enviar}';

    protected $description = 'Envia o resumo da semana anterior a quem teve novidades nela.';

    public function handle(Recap $recap): int
    {
        $from = CarbonImmutable::now()->subWeek()->startOfWeek();
        $to = $from->endOfWeek();
        $dryRun = (bool) $this->option('dry-run');
        $sent = 0;
        foreach ($this->candidates($from, $to)->chunk(200) as $ids) {
            $users = User::query()->active()->whereKey($ids->all())
                ->whereDoesntHave('notifications', fn ($notices) => $notices->where('social_kind', 'weekly_summary')
                    ->where('created_at', '>', $to))
                ->get();
            foreach ($users as $user) {
                $week = $recap->week($user, $from);
                if (! Recap::eventful($week)) {
                    continue;
                }
                $this->line("  · usuário {$user->id}");
                if (! $dryRun) {
                    $user->notify(new WeeklySummary($week['week_start'], [
                        'completed_count' => $week['completed_count'],
                        'episodes' => $week['episodes'],
                        'reviews_count' => $week['reviews_count'],
                        'new_followers' => $week['new_followers'],
                        'achievements' => count($week['achievements']),
                    ]));
                }
                $sent++;
            }
        }
        $this->info($dryRun ? "Simulação: {$sent} resumo(s) seriam enviados." : "{$sent} resumo(s) da semana enviados.");

        return self::SUCCESS;
    }

    /**
     * Quem pode ter tido novidade na semana. A conta exata sai de Recap::week, só para estes.
     *
     * @return Collection<int, int>
     */
    private function candidates(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return DB::table('franchise_lists')->whereBetween('completed_at', [$from, $to])->pluck('user_id')
            ->merge(DB::table('anime_lists')->join('franchise_lists', 'franchise_lists.id', '=', 'anime_lists.franchise_list_id')
                ->whereBetween('anime_lists.completed_at', [$from, $to])->pluck('franchise_lists.user_id'))
            ->merge(DB::table('follows')->whereBetween('created_at', [$from, $to])->pluck('following_id'))
            ->merge(DB::table('user_achievements')->whereBetween('earned_at', [$from, $to])->pluck('user_id'))
            ->merge($this->reviewers($from, $to))
            ->map(fn ($id) => (int) $id)->unique()->sort()->values();
    }

    /** @return Collection<int, int> */
    private function reviewers(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $published = DB::table('review_publications')->whereBetween('review_publications.created_at', [$from, $to]);

        return (clone $published)->join('franchise_lists', 'franchise_lists.id', '=', 'review_publications.franchise_list_id')->pluck('franchise_lists.user_id')
            ->merge((clone $published)->join('anime_lists', 'anime_lists.id', '=', 'review_publications.anime_list_id')
                ->join('franchise_lists', 'franchise_lists.id', '=', 'anime_lists.franchise_list_id')->pluck('franchise_lists.user_id'))
            ->merge((clone $published)->join('character_lists', 'character_lists.id', '=', 'review_publications.character_list_id')->pluck('character_lists.user_id'));
    }
}
