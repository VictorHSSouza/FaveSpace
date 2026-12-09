<?php

namespace App\Console\Commands;

use App\Models\Anime;
use App\Models\AnimeListStatus;
use App\Models\User;
use App\Notifications\SeasonPremiering;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Avisa quem tem um anime na biblioteca que uma temporada dele estreia nos próximos dias. Só para
 * estreias com dia conhecido: o catálogo grava "2027" como 2027-01-01, então uma data sem precisão
 * conhecida (importada antes de start_date_precision) só conta se não cair no dia 1º. Cada pessoa
 * recebe um aviso por temporada, e só se ainda não marcou a temporada (ou só planeja ver) e não
 * desistiu do anime.
 */
class NotifySeasonPremieres extends Command
{
    protected $signature = 'anime:notify-premieres
        {--days=7 : Quantos dias antes da estreia avisar}
        {--dry-run : Só lista quem seria avisado, sem enviar}';

    protected $description = 'Avisa na biblioteca quando uma temporada nova de um anime estreia em breve.';

    public function handle(): int
    {
        $today = now()->toDateString();
        $until = now()->addDays(max(0, (int) $this->option('days')))->toDateString();
        $statuses = AnimeListStatus::query()->pluck('id', 'status');
        $dryRun = (bool) $this->option('dry-run');

        $premieres = Anime::query()
            ->forActiveProvider()
            ->withoutHentai()
            ->whereIn('status', ['NOT_YET_RELEASED', 'RELEASING'])
            ->whereDate('start_date', '>=', $today)
            ->whereDate('start_date', '<=', $until)
            ->get(['id', 'title', 'start_date', 'start_date_precision'])
            ->filter(fn (Anime $anime) => $anime->start_date_precision === 'day'
                || ($anime->start_date_precision === null && $anime->start_date->day !== 1));

        $sent = 0;
        foreach ($premieres as $anime) {
            $recipients = DB::table('anime_lists as al')
                ->join('franchise_lists as fl', 'fl.id', '=', 'al.franchise_list_id')
                ->where('al.anime_id', $anime->id)
                ->where(fn ($season) => $season->whereNull('al.status_id')->orWhere('al.status_id', $statuses['Plan to Watch'] ?? 0))
                ->where(fn ($list) => $list->whereNull('fl.status_id')->orWhere('fl.status_id', '<>', $statuses['Dropped'] ?? 0))
                ->whereNotExists(fn ($sent) => $sent->selectRaw('1')->from('notifications')
                    ->whereColumn('notifications.notifiable_id', 'fl.user_id')
                    ->where('notifications.notifiable_type', (new User)->getMorphClass())
                    ->where('notifications.anime_id', $anime->id))
                ->get(['fl.user_id', 'fl.id as list_id']);

            foreach ($recipients as $recipient) {
                $this->line(sprintf('  · %s (%s) → usuário %d', $anime->title, $anime->start_date->toDateString(), $recipient->user_id));
                if (! $dryRun && ($user = User::find($recipient->user_id))) {
                    $user->notify(new SeasonPremiering($anime->id, (int) $recipient->list_id, $anime->start_date->toDateString()));
                }
                $sent++;
            }
        }

        $this->info($dryRun ? "Simulação: {$sent} aviso(s) seriam enviados." : "{$sent} aviso(s) de estreia enviados.");

        return self::SUCCESS;
    }
}
