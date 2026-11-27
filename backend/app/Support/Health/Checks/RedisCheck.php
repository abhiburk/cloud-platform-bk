<?php

declare(strict_types=1);

namespace App\Support\Health\Checks;

use App\Support\Health\HealthCheck;
use Illuminate\Support\Facades\Redis;

final class RedisCheck implements HealthCheck
{
    public function name(): string
    {
        return 'redis';
    }

    public function check(): bool
    {
        $pong = Redis::connection()->command('ping');

        return $pong === true || (is_string($pong) && str_contains(strtoupper($pong), 'PONG'));
    }
}
