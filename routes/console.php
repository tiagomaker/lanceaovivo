<?php

use App\Analytics\Recorder;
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

// Automatic import of the competitions the master picked (does nothing while switched off).
Schedule::command('games:auto-import')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10)
    ->runInBackground();

// Analytics: who is online, every minute (for the peak and the chart), and old detail pruned nightly.
Schedule::call(fn () => app(Recorder::class)->snapshotOnline())
    ->name('analytics:online')
    ->everyMinute()
    ->withoutOverlapping(2);

Schedule::call(fn () => app(Recorder::class)->prune())
    ->name('analytics:prune')
    ->daily();
