<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
 * The timed jobs of the Java app (module 16). One cron entry runs them:
 *   * * * * * cd /path/to/hrms-laravel && php artisan schedule:run >> /dev/null 2>&1
 * They are called in the same process, because shared hosts often forbid starting new ones.
 */
foreach ([
    'hrms:medical-leave-checks' => fn ($task) => $task->hourly(),
    'hrms:leave-reminders' => fn ($task) => $task->dailyAt('08:00'),
    'hrms:leave-balance-maintenance' => fn ($task) => $task->dailyAt('08:00'),
    'hrms:cash-advance-checks' => fn ($task) => $task->dailyAt('08:15'),
] as $command => $when) {
    $when(Schedule::call(fn () => Artisan::call($command))->name($command)->withoutOverlapping(60));
}
