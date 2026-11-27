<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Health;

use Illuminate\Support\Facades\Redis;
use Modules\Shared\Contracts\HealthCheck;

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
