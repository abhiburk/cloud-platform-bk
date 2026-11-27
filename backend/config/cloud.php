<?php

declare(strict_types=1);

use App\Support\Health\Checks\DatabaseCheck;
use App\Support\Health\Checks\QueueCheck;
use App\Support\Health\Checks\RedisCheck;
use App\Support\Health\Checks\SchedulerCheck;

/*
| Cloud Platform settings that are not part of a Laravel package config.
| Architecture: docs/architecture/api-standards.md, reliability-architecture.md.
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
        // topic => class implementing App\Support\Outbox\OutboxHandler. Modules register their topics here.
        'handlers' => [],
        'batch_size' => 100,
        'max_attempts' => 12,
        'backoff_base_seconds' => 30,
        'backoff_cap_seconds' => 3600,
        // A dispatched message is not re-dispatched for this long while its job runs.
        'lease_seconds' => 300,
        'queue' => 'default',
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
