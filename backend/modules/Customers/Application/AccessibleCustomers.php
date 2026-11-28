<?php

declare(strict_types=1);

namespace Modules\Customers\Application;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Customers\Contracts\CustomerAccess;
use Modules\Customers\Contracts\CustomerRef;
use Modules\Customers\Contracts\ResellerRef;
use Modules\Customers\Domain\Models\Customer;

/** Customers and resellers a portal user may see; anything else is treated as not existing (404). */
final readonly class AccessibleCustomers
{
    public function __construct(private CustomerAccess $access) {}

    /** @return list<string> */
    public function customerIds(Authenticatable $user): array
    {
        return array_values(array_filter(
            $this->access->customerIdsFor($user),
            static fn (string $id): bool => method_exists($user, 'can') && $user->can('customer.view', new CustomerRef($id)),
        ));
    }

    public function customer(Authenticatable $user, string $customerId): ?Customer
    {
        return in_array($customerId, $this->customerIds($user), true) ? Customer::query()->find($customerId) : null;
    }

    /** @return list<string> */
    public function resellerIds(Authenticatable $user): array
    {
        return array_values(array_filter(
            $this->access->resellerIdsFor($user),
            static fn (string $id): bool => method_exists($user, 'can') && $user->can('reseller.view', new ResellerRef($id)),
        ));
    }
}
