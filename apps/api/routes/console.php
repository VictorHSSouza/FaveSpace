<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Schedule;

Schedule::command('sanctum:prune-expired --hours=24')->daily();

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

Schedule::command('anime:rebuild-franchises')
    ->everyFifteenMinutes()
    ->withoutOverlapping(60);

if ($bulkImportEnabled) {
    Schedule::command('character:import')
        ->everyMinute()
        ->withoutOverlapping(30);

    Schedule::command('character:reset-import')->weeklyOn(1, '00:00');
}
