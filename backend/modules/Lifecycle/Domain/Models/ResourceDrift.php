<?php

declare(strict_types=1);

namespace Modules\Lifecycle\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * A difference between what the provider decided (service/management state) and what the infrastructure reports.
 *
 * @property string $resource_id
 * @property string $connection_id
 * @property string $kind running_while_suspended|present_after_termination|missing_while_managed
 * @property string $status open|resolved
 * @property string|null $details
 * @property string|null $reconcile_operation_id
 * @property string|null $resolution cleared|acknowledged
 * @property string|null $resolved_by
 * @property CarbonImmutable $detected_at
 * @property CarbonImmutable|null $resolved_at
 */
final class ResourceDrift extends TenantModel
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['detected_at' => 'immutable_datetime', 'resolved_at' => 'immutable_datetime'];
    }
}
