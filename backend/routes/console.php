<?php

declare(strict_types=1);

use App\Support\Health\Checks\SchedulerCheck;
use Illuminate\Support\Facades\Schedule;

Schedule::call(SchedulerCheck::beat(...))->name('scheduler-heartbeat')->everyMinute();
Schedule::command('cloud:outbox:relay')->everyMinute()->withoutOverlapping();
Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('queue:prune-failed', ['--hours' => 24 * 14])->daily();
