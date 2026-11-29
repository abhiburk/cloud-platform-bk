<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Domain\Models;

use Modules\Shared\Domain\TenantModel;

/**
 * Response and resolution targets for a priority, optionally per department.
 *
 * @property string $id
 * @property string $name
 * @property string|null $department_id
 * @property string $priority
 * @property int $first_response_minutes
 * @property int $resolution_minutes
 * @property bool $business_hours
 * @property bool $escalate_priority
 */
final class SlaPolicy extends TenantModel
{
    protected $table = 'helpdesk_sla_policies';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['first_response_minutes' => 'integer', 'resolution_minutes' => 'integer', 'business_hours' => 'boolean', 'escalate_priority' => 'boolean'];
    }
}
