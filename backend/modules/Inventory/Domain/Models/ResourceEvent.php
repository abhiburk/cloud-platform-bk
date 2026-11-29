<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * One entry in a resource's history: observed provider state changes, lifecycle steps, drift, schedule runs.
 *
 * @property string $resource_id
 * @property string $kind
 * @property string|null $from_state
 * @property string|null $to_state
 * @property string|null $actor
 * @property string|null $message
 * @property string|null $operation_id
 * @property CarbonImmutable $created_at
 */
final class ResourceEvent extends TenantModel
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
