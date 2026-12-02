<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Matches with an automatic feed. Each feed decides how often it actually polls (1 or 2 minutes while live).
Schedule::command('feeds:sync')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground();
