<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Models;

use Modules\Shared\Domain\TenantModel;

/**
 * An image customers may order machines from: a discovered template the provider chose to offer (Phase 10).
 *
 * @property string $connection_id
 * @property string $template_item_id
 * @property string $name
 * @property string $os_family linux|windows|bsd|other
 * @property string $status active|inactive
 */
final class Image extends TenantModel
{
    protected $fillable = ['connection_id', 'template_item_id', 'name', 'os_family', 'status'];

    protected $attributes = ['status' => 'active'];
}
