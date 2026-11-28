<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Shared\Domain\TenantModel;

/**
 * A customer's account on one provider connection (e.g. a CloudStack account in a domain), mapped explicitly.
 *
 * @property string $customer_id
 * @property string $connection_id
 * @property string $inventory_item_id
 * @property string $external_account_id
 * @property string|null $external_domain_id
 */
final class ProviderAccount extends TenantModel
{
    protected $guarded = [];

    /** @return BelongsTo<InventoryItem, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }
}
