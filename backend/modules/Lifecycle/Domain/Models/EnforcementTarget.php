<?php

declare(strict_types=1);

namespace Modules\Lifecycle\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * One resource a directive acts on, carried out as a lifecycle request.
 *
 * @property string $id
 * @property string $enforcement_id
 * @property string $resource_id
 * @property string|null $lifecycle_request_id
 * @property string $status pending|completed|skipped|failed
 * @property string|null $message
 * @property CarbonImmutable|null $completed_at
 */
final class EnforcementTarget extends TenantModel
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['completed_at' => 'immutable_datetime'];
    }
}
