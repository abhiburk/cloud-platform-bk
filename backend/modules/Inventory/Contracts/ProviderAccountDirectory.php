<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts;

interface ProviderAccountDirectory
{
    /** The provider account new resources of the customer are created in on that connection; null when unmapped. */
    public function forCustomer(string $customerId, string $connectionId): ?ProviderAccountRef;
}
