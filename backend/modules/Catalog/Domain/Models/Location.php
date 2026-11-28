<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Models;

use Modules\Shared\Domain\TenantModel;

/**
 * A customer-facing place ("Mumbai") backed by exactly one discovered zone of one connection. Customers never need
 * to see connection or zone names.
 *
 * @property string $connection_id
 * @property string $zone_item_id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property string $status active|inactive
 */
final class Location extends TenantModel
{
    protected $fillable = ['code', 'name', 'description'];

    protected $attributes = ['status' => 'active'];
}
