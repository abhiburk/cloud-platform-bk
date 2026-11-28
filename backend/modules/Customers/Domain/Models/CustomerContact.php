<?php

declare(strict_types=1);

namespace Modules\Customers\Domain\Models;

use Modules\Shared\Domain\TenantModel;

/**
 * A person to contact at a customer (operational: outages, maintenance, support). Billing contacts are CloudBill's.
 *
 * @property string $customer_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string $role primary|technical|operations|other
 * @property bool $is_primary
 */
final class CustomerContact extends TenantModel
{
    public const ROLES = ['primary', 'technical', 'operations', 'other'];

    protected $fillable = ['name', 'email', 'phone', 'role', 'is_primary'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }
}
