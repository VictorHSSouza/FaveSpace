<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Schedule;

// Artisan::command('inspire', function () {
//     $this->comment(Inspiring::quote());
// })->purpose('Display an inspiring quote');

Schedule::command('anime:import')->everyMinute();
Schedule::command('anime:reset-import')->weeklyOn(1, '00:00');
Schedule::command('anime:import-relations')->everyMinute();
Schedule::command('anime:reset-import-relations')->weeklyOn(1, '00:00');
Schedule::command('character:import')->everyMinute();
Schedule::command('character:reset-import')->weeklyOn(1, '00:00');