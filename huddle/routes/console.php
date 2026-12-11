<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('digest:send')->weeklyOn(6, '9:00');
Schedule::command('membership:reconcile-payments')->everyFifteenMinutes();
Schedule::command('membership:prune-imports')->daily();
