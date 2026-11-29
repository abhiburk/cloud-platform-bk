<?php

declare(strict_types=1);

namespace Modules\Customers\Contracts;

/** Customer ownership facts for access decisions in higher modules (Identity). Current tenant only. */
interface CustomerDirectory
{
    public function ownership(string $customerId): ?CustomerOwnership;

    /**
     * Customers owned by the given resellers (active resellers only).
     *
     * @param  list<string>  $resellerIds
     * @return list<string>
     */
    public function customerIdsOwnedBy(array $resellerIds): array;

    /** Status of a reseller of the current tenant, or null. */
    public function resellerStatus(string $resellerId): ?string;

    /** @return list<string> ids of the tenant's active customers */
    public function activeCustomerIds(): array;
}
