<?php

use App\Models\AccessLog;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Schedule;

Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Registro de acessos: 6 meses (Marco Civil, art. 15).
Schedule::command('model:prune', ['--model' => [AccessLog::class]])->dailyAt('04:00')->withoutOverlapping(60);

// Artisan::command('inspire', function () {
//     $this->comment(Inspiring::quote());
// })->purpose('Display an inspiring quote');

$bulkImportEnabled = config('services.anime.bulk_import_enabled')
    && (config('services.anime.provider') !== 'anilist' || ! app()->isProduction() || config('services.anilist.public_use_approved'));

if ($bulkImportEnabled) {
    Schedule::command('anime:import')
        ->everyMinute()
        ->withoutOverlapping(30);

    Schedule::command('anime:reset-import')->weeklyOn(1, '00:00');

    Schedule::command('anime:import-relations')
        ->everyMinute()
        ->withoutOverlapping(30);

    Schedule::command('anime:reset-import-relations')->weeklyOn(1, '00:00');
}

// O TMDB limita o cache a 6 meses: renova o que estiver para vencer.
if (config('services.anime.provider') === 'tmdb') {
    Schedule::command('catalog:refresh')->everyFiveMinutes()->withoutOverlapping(30);
}

// Avisa quem tem o anime na biblioteca uma semana antes da estreia de uma temporada nova.
Schedule::command('anime:notify-premieres')->dailyAt('09:00')->withoutOverlapping(60);

// Desafios: falta um dia e resultado a cada hora; os que abriram, num aviso só por dia.
Schedule::command('challenges:notify')->hourly()->withoutOverlapping(30);
Schedule::command('challenges:notify --announce')->dailyAt('09:00')->withoutOverlapping(30);

// Resumo da semana anterior, na segunda de manhã, para quem fez algo nela.
Schedule::command('summary:weekly')->weeklyOn(1, '09:00')->withoutOverlapping(60);

// Contas com exclusão pedida há mais de 30 dias e arquivos de "baixar meus dados" vencidos.
Schedule::command('accounts:purge-deleted')->dailyAt('03:30')->withoutOverlapping(60);

Schedule::command('anime:rebuild-franchises')
    ->everyFifteenMinutes()
    ->withoutOverlapping(60);

if ($bulkImportEnabled) {
    Schedule::command('character:import')
        ->everyMinute()
        ->withoutOverlapping(30);

    Schedule::command('character:reset-import')->weeklyOn(1, '00:00');
}
