<?php

namespace App\Console\Commands;

use App\Services\ChallengeNotices;
use Illuminate\Console\Command;

/**
 * Avisos de desafio que dependem da hora: falta um dia e resultado, a cada rodada; desafios novos,
 * com `--announce`, uma vez por dia, para os que abrem no mesmo dia chegarem num aviso só.
 */
class NotifyChallenges extends Command
{
    protected $signature = 'challenges:notify
        {--announce : Avisa também dos desafios que começaram a valer}';

    protected $description = 'Avisa quando um desafio abre, está para acabar ou tem resultado.';

    public function handle(ChallengeNotices $notices): int
    {
        $opened = $this->option('announce') ? $notices->announce() : 0;
        $ending = $notices->remindEnding();
        $results = $notices->sendResults();
        $this->info("Avisos enviados: {$opened} de desafio novo, {$ending} de fim próximo, {$results} de resultado.");

        return self::SUCCESS;
    }
}
