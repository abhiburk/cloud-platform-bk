<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure;

use Modules\Identity\Contracts\PendingCustomerAccess;

/** Default until the onboarding module says otherwise: a pending customer can do nothing. */
final class DenyPendingCustomers implements PendingCustomerAccess
{
    public function allowsPermission(string $permission): bool
    {
        return false;
    }

    public function allowsRoute(string $routeName): bool
    {
        return false;
    }
}
