<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('pcms:dispatch-content')->everyMinute()->withoutOverlapping();
Schedule::command('pcms:aggregate-analytics')->hourly()->withoutOverlapping();
