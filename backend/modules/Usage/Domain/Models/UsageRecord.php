<?php

declare(strict_types=1);

namespace Modules\Usage\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * A normalised usage fact (canonical meter and unit). Versioned: a correction adds version n+1 and supersedes the
 * previous one, which is kept. `event_id` is deterministic, so delivering it twice is harmless.
 *
 * @property string $connection_id
 * @property string $raw_record_id
 * @property string $identity_key
 * @property int $version
 * @property string $status current|superseded
 * @property string|null $supersedes_id
 * @property string $event_id
 * @property string|null $resource_id
 * @property string|null $customer_id
 * @property string|null $resource_type
 * @property string $provider_resource_id
 * @property string $meter
 * @property string $unit
 * @property string $quantity
 * @property CarbonImmutable $period_start
 * @property CarbonImmutable $period_end
 * @property array<string, scalar|null> $attributes
 * @property string $delivery_status pending|held|not_billable|delivered|failed
 * @property CarbonImmutable $collected_at
 */
final class UsageRecord extends TenantModel
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['version' => 'integer', 'attributes' => 'array', 'period_start' => 'immutable_datetime', 'period_end' => 'immutable_datetime',
            'collected_at' => 'immutable_datetime'];
    }
}
