<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Scheduled tasks, run by the "scheduler" container (php artisan schedule:work).
 */

// Nightly backup (decision 0018).
Schedule::command('app:backup')->dailyAt('03:00')->withoutOverlapping();

// Catch-up when the computer was off at night: back up if the newest backup is older than 25 hours.
Schedule::command('app:backup --if-older-than=25')->hourlyAt(30)->withoutOverlapping();
