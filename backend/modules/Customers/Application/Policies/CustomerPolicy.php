<?php

declare(strict_types=1);

namespace Modules\Customers\Application\Policies;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Modules\Customers\Domain\Models\Customer;

/**
 * Staff act with tenant-wide permissions (customers.*); portal users within customers they reach through a
 * membership or their reseller (customer.*, decided by Identity's Authorizer for *that* customer).
 */
final class CustomerPolicy
{
    public function viewAny(Authorizable $user): bool
    {
        return $user->can('customers.view');
    }

    public function view(Authorizable $user, Customer $customer): bool
    {
        return $user->can('customers.view') || $user->can('customer.view', $customer);
    }

    public function create(Authorizable $user): bool
    {
        return $user->can('customers.manage');
    }

    public function update(Authorizable $user, Customer $customer): bool
    {
        return $user->can('customers.manage') || $user->can('customer.update', $customer);
    }

    public function delete(Authorizable $user, Customer $customer): bool
    {
        return false; // Customers are closed, never deleted (history, billing links).
    }
}
