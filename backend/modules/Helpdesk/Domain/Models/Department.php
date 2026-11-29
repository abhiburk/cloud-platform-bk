<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Domain\Models;

use Modules\Shared\Domain\TenantModel;

/**
 * @property string $id
 * @property string $name
 * @property string|null $email
 * @property bool $active
 */
final class Department extends TenantModel
{
    protected $table = 'helpdesk_departments';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
