<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Domain\Models;

use Modules\Shared\Domain\TenantModel;

/**
 * @property string $id
 * @property string $name
 * @property string $slug
 * @property int $sort
 */
final class KbCategory extends TenantModel
{
    protected $guarded = [];
}
