<?php

declare(strict_types=1);

namespace Modules\Lifecycle\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Lifecycle\Contracts\LifecycleTransition;
use Modules\Shared\Domain\TenantModel;

/**
 * @property string $resource_id
 * @property LifecycleTransition $transition
 * @property string $status requested|pending|completed|failed|cancelled
 * @property string $source staff|customer|schedule|policy|reconcile|system
 * @property string|null $requested_by_type
 * @property string|null $requested_by_id
 * @property string|null $reason
 * @property array<string, mixed> $metadata
 * @property string|null $operation_id
 * @property string|null $error
 * @property CarbonImmutable|null $scheduled_for
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable $created_at
 */
final class LifecycleRequest extends TenantModel
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'transition' => LifecycleTransition::class,
            'metadata' => 'array',
            'scheduled_for' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
