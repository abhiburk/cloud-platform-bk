<?php

declare(strict_types=1);

namespace Modules\Customers\Application\Policies;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Modules\Customers\Domain\Models\Customer;

/**
 * Staff act with tenant-wide permissions (customers.*); portal users only within customers they are members of
 * (customer.*, checked against their role in *that* customer). Permission checks resolve through Identity's gate.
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
        return $user->can('customers.manage');
    }

    public function delete(Authorizable $user, Customer $customer): bool
    {
        return false; // Customers are suspended, never deleted (history, billing links).
    }
}
