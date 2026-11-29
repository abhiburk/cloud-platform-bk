<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Domain\Models;

use Modules\Shared\Domain\TenantModel;

/**
 * @property string $id
 * @property string $name
 * @property string|null $department_id
 * @property bool $active
 * @property int $sort
 */
final class TicketCategory extends TenantModel
{
    protected $table = 'helpdesk_categories';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'sort' => 'integer'];
    }
}
