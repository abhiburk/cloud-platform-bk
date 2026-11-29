<?php

declare(strict_types=1);

namespace Modules\Webhooks\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * @property string $id
 * @property string $endpoint_id
 * @property string $event_id
 * @property string $event_type
 * @property array<string, mixed> $payload
 * @property string $status pending|delivered|failed
 * @property int $attempts
 * @property CarbonImmutable|null $next_attempt_at
 * @property int|null $last_status_code
 * @property string|null $last_error
 * @property int|null $last_duration_ms
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable $created_at
 */
final class WebhookDelivery extends TenantModel
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array', 'attempts' => 'integer', 'next_attempt_at' => 'immutable_datetime', 'last_status_code' => 'integer',
            'last_duration_ms' => 'integer', 'delivered_at' => 'immutable_datetime'];
    }
}
