<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure;

use Modules\Inventory\Contracts\ProviderAccountDirectory;
use Modules\Inventory\Contracts\ProviderAccountRef;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\Inventory\Domain\Models\ProviderAccount;

final class EloquentProviderAccountDirectory implements ProviderAccountDirectory
{
    public function forCustomer(string $customerId, string $connectionId): ?ProviderAccountRef
    {
        $mapping = ProviderAccount::query()->where('customer_id', $customerId)->where('connection_id', $connectionId)->first();
        $name = $mapping === null ? null : InventoryItem::query()->whereKey($mapping->inventory_item_id)->value('name');

        return $mapping === null || ! is_string($name) ? null
            : new ProviderAccountRef($customerId, $connectionId, $mapping->external_account_id, $mapping->external_domain_id, $name);
    }
}
