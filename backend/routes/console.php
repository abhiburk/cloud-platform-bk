<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;
use Modules\Shared\Infrastructure\Health\SchedulerCheck;

Schedule::call(SchedulerCheck::beat(...))->name('scheduler-heartbeat')->everyMinute();
Schedule::command('cloud-platform:outbox:relay')->everyMinute()->withoutOverlapping();
Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('queue:prune-failed', ['--hours' => 24 * 14])->daily();
