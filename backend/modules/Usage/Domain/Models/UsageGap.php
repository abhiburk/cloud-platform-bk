<?php

declare(strict_types=1);

namespace Modules\Usage\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * A final day without the usage a resource should have produced (e.g. a machine with no allocated hours).
 *
 * @property string $resource_id
 * @property string $meter
 * @property CarbonImmutable $day
 * @property string $status open|resolved
 * @property CarbonImmutable $detected_at
 * @property CarbonImmutable|null $resolved_at
 */
final class UsageGap extends TenantModel
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['day' => 'immutable_date', 'detected_at' => 'immutable_datetime', 'resolved_at' => 'immutable_datetime'];
    }
}
