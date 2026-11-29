<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;
use Modules\Shared\Infrastructure\Health\SchedulerCheck;

Schedule::call(SchedulerCheck::beat(...))->name('scheduler-heartbeat')->everyMinute();
Schedule::command('cloud-platform:outbox:relay')->everyMinute()->withoutOverlapping();
Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('cloud-platform:connections:check')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('cloud-platform:inventory:sync')->everyTenMinutes()->withoutOverlapping();
Schedule::command('cloud-platform:operations:sweep')->everyMinute()->withoutOverlapping();
Schedule::command('cloud-platform:lifecycle:run')->everyMinute()->withoutOverlapping();
Schedule::command('cloud-platform:enforcement:run')->everyMinute()->withoutOverlapping()->runInBackground();
Schedule::command('cloud-platform:orders:sweep')->everyMinute()->withoutOverlapping();
Schedule::command('cloud-platform:webhooks:dispatch')->everyMinute()->withoutOverlapping();
Schedule::command('cloud-platform:ops:alerts')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('cloud-platform:helpdesk:sla')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('cloud-platform:usage:collect')->hourly()->withoutOverlapping();
Schedule::command('cloud-platform:billing:retry')->hourly()->withoutOverlapping();
Schedule::command('cloud-platform:billing:sync')->everyTenMinutes()->withoutOverlapping()->runInBackground();
Schedule::command('cloud-platform:billing:reconcile')->dailyAt('03:30')->withoutOverlapping()->runInBackground();
Schedule::command('queue:prune-failed', ['--hours' => 24 * 14])->daily();
