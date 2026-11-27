<?php

declare(strict_types=1);

use Modules\Shared\Infrastructure\Health\DatabaseCheck;
use Modules\Shared\Infrastructure\Health\QueueCheck;
use Modules\Shared\Infrastructure\Health\RedisCheck;
use Modules\Shared\Infrastructure\Health\SchedulerCheck;

/*
| Cloud Platform settings that are not part of a Laravel package config.
| Architecture: docs/API_STANDARDS.md, docs/RELIABILITY.md.
*/

return [

    'errors' => [
        // Base of the RFC 9457 "type" URI; the error code is appended.
        'type_base_url' => env('CLOUD_ERRORS_TYPE_BASE_URL', 'https://docs.cloud-platform.dev/errors'),
    ],

    'idempotency' => [
        'retention_hours' => (int) env('CLOUD_IDEMPOTENCY_RETENTION_HOURS', 24),
        'lock_timeout_seconds' => 5,
    ],

    'outbox' => [
        // topic => class implementing Modules\Shared\Contracts\OutboxHandler. Modules register their topics here.
        'handlers' => [],
        'batch_size' => 100,
        'max_attempts' => 12,
        'backoff_base_seconds' => 30,
        'backoff_cap_seconds' => 3600,
        // A dispatched message is not re-dispatched for this long while its job runs.
        'lease_seconds' => 300,
        'queue' => 'default',
    ],

    'licensing' => [
        // "development" = everything allowed (never in production). Anything else = unlicensed until Phase 22.
        'driver' => env('CLOUD_PLATFORM_LICENSING_DRIVER', 'unlicensed'),
    ],

    'health' => [
        'checks' => [
            DatabaseCheck::class,
            RedisCheck::class,
            QueueCheck::class,
            SchedulerCheck::class,
        ],
        // The scheduler writes a heartbeat every minute; older than this means it is not running.
        'scheduler_max_age_seconds' => 150,
    ],

];
