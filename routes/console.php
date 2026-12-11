<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Scheduled tasks, run by the "scheduler" container (php artisan schedule:work).
 */

// Nightly backup (decision 0018).
Schedule::command('app:backup')->dailyAt('03:00')->withoutOverlapping();

// Catch-up when the computer was off at night: back up if the newest backup is older than 25 hours.
Schedule::command('app:backup --if-older-than=25')->hourlyAt(30)->withoutOverlapping();

// AI work left waiting: offers to analyse, alert e-mails of an unknown format (decision 0058).
Schedule::command('ai:process-pending')->everyFifteenMinutes()->withoutOverlapping();

// Run summaries whose analyses still wait after 30 minutes, notifications n8n did not take yet (decisions 0062 and 0063).
Schedule::command('notifications:process')->everyFiveMinutes()->withoutOverlapping();
