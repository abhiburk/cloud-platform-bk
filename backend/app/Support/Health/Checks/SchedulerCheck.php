<?php

declare(strict_types=1);

namespace App\Support\Health\Checks;

use App\Support\Health\HealthCheck;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

/** The scheduler writes a heartbeat every minute (routes/console.php); a stale or missing one means it is down. */
final class SchedulerCheck implements HealthCheck
{
    public const CACHE_KEY = 'cloud:scheduler:heartbeat';

    public function name(): string
    {
        return 'scheduler';
    }

    public function check(): bool
    {
        // The Redis cache store returns numbers as strings.
        $beat = Cache::get(self::CACHE_KEY);

        return is_numeric($beat) && Date::now()->getTimestamp() - (int) $beat <= config()->integer('cloud.health.scheduler_max_age_seconds');
    }

    public static function beat(): void
    {
        Cache::forever(self::CACHE_KEY, Date::now()->getTimestamp());
    }
}
