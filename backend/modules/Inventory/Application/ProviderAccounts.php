<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\Inventory\Domain\Models\ProviderAccount;
use Modules\ProviderConnections\Contracts\Data\InventoryKind;
use Modules\Shared\Infrastructure\Audit\Audit;

/** Maps discovered provider accounts to customers, explicitly and audited on the customer (Phase 6). */
final readonly class ProviderAccounts
{
    public function __construct(private CustomerDirectory $customers, private Audit $audit, private ResourceReconciler $resources) {}

    public function map(string $customerId, string $accountItemId): ProviderAccount
    {
        $ownership = $this->customers->ownership($customerId);
        if ($ownership === null || $ownership->isClosed()) {
            throw ValidationException::withMessages(['customer_id' => 'Unknown or closed customer.']);
        }

        $account = InventoryItem::query()->whereKey($accountItemId)->where('kind', InventoryKind::Account->value)->whereNull('removed_at')->first()
            ?? throw ValidationException::withMessages(['inventory_item_id' => 'Choose a discovered account that still exists.']);

        return DB::transaction(function () use ($customerId, $account): ProviderAccount {
            if (ProviderAccount::query()->where('connection_id', $account->connection_id)->where('external_account_id', $account->external_id)->exists()) {
                throw ValidationException::withMessages(['inventory_item_id' => 'This account is already mapped to a customer.']);
            }
            if (ProviderAccount::query()->where('customer_id', $customerId)->where('connection_id', $account->connection_id)->exists()) {
                throw ValidationException::withMessages(['inventory_item_id' => 'The customer already has an account on this connection.']);
            }

            $domain = $account->parent_id !== null ? InventoryItem::query()->whereKey($account->parent_id)->value('external_id') : null;
            $mapping = ProviderAccount::query()->create([
                'customer_id' => $customerId,
                'connection_id' => $account->connection_id,
                'inventory_item_id' => $account->id,
                'external_account_id' => $account->external_id,
                'external_domain_id' => is_string($domain) ? $domain : null,
            ]);
            $this->audit->recordFor('customer', $customerId, 'customer.provider_account_mapped', [
                'connection_id' => $account->connection_id, 'account' => $account->name, 'external_account_id' => $account->external_id,
            ]);
            $this->resources->reassignAccount($account->connection_id, $account->external_id);

            return $mapping;
        });
    }

    public function unmap(ProviderAccount $mapping): void
    {
        DB::transaction(function () use ($mapping): void {
            $mapping->delete();
            $this->resources->reassignAccount($mapping->connection_id, $mapping->external_account_id);
            $this->audit->recordFor('customer', $mapping->customer_id, 'customer.provider_account_unmapped', [
                'connection_id' => $mapping->connection_id, 'external_account_id' => $mapping->external_account_id,
            ]);
        });
    }
}
