<?php

declare(strict_types=1);

namespace Modules\Customers\Infrastructure;

use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Customers\Contracts\CustomerOwnership;
use Modules\Customers\Domain\Models\Customer;
use Modules\Customers\Domain\Models\Reseller;
use Modules\Shared\Domain\Scalar;

final class EloquentCustomerDirectory implements CustomerDirectory
{
    public function ownership(string $customerId): ?CustomerOwnership
    {
        $customer = Customer::query()->with('reseller')->find($customerId);

        return $customer === null ? null : new CustomerOwnership($customer->id, $customer->status, $customer->reseller_id, $customer->reseller?->status);
    }

    public function customerIdsOwnedBy(array $resellerIds): array
    {
        if ($resellerIds === []) {
            return [];
        }

        return Scalar::strings(Customer::query()
            ->whereIn('reseller_id', Reseller::query()->whereIn('id', $resellerIds)->where('status', Reseller::STATUS_ACTIVE)->select('id'))
            ->pluck('id'));
    }

    public function resellerStatus(string $resellerId): ?string
    {
        $status = Reseller::query()->whereKey($resellerId)->value('status');

        return is_string($status) ? $status : null;
    }

    public function activeCustomerIds(): array
    {
        return Scalar::strings(Customer::query()->where('status', 'active')->orderBy('id')->pluck('id'));
    }
}
