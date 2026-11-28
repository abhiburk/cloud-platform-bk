<?php

declare(strict_types=1);

namespace Modules\Storage\Application;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\OfferingChoices;
use Modules\Inventory\Contracts\InventoryLookup;
use Modules\Inventory\Contracts\ProviderAccountDirectory;
use Modules\Operations\Contracts\OperationSummary;
use Modules\Operations\Contracts\ResourceActions;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

/**
 * Provider Admin creation of volumes (Phase 9). Billable creation is staff-only until orders and preauthorisation
 * exist (Phase 10). The volume is created in the customer's mapped provider account from a published storage offering.
 */
final readonly class StorageProvisioning
{
    public function __construct(
        private ResourceActions $actions,
        private OfferingChoices $offerings,
        private ProviderAccountDirectory $accounts,
        private InventoryLookup $inventory,
    ) {}

    public function createVolume(string $customerId, string $connectionId, string $zoneItemId, string $offeringId, string $name, ?int $sizeGb, Authorizable $staff): OperationSummary
    {
        $account = $this->accounts->forCustomer($customerId, $connectionId)
            ?? throw ValidationException::withMessages(['customer_id' => 'The customer has no provider account on this connection; map one first.']);
        $offering = $this->offerings->find('storage', $offeringId, $connectionId, $zoneItemId);
        $zone = $this->inventory->find($zoneItemId);
        if ($offering === null || $offering->providerItemExternalId === null || $zone === null) {
            throw ValidationException::withMessages(['offering_id' => 'Choose a published storage offering available at this location.']);
        }
        $custom = ($offering->providerItemAttributes['customizable'] ?? false) === true;
        $size = $custom ? ($sizeGb ?? $offering->sizeGb) : $offering->sizeGb;
        if ($size === null || $size < 1) {
            throw ValidationException::withMessages(['size_gb' => 'Enter the size.']);
        }

        return $this->actions->create('storage.volume.create', StorageOperationHandler::class, Capability::StorageVolumes, 'storage.manage', $connectionId, [
            'customer_id' => $customerId,
            'offering_id' => $offering->offeringId,
            'name' => mb_substr($name, 0, 100),
            'size_gb' => $size,
            'custom_size' => $custom,
            'zone_external_id' => $zone->externalId,
            'disk_offering_id' => $offering->providerItemExternalId,
            'account_external_id' => $account->externalAccountId,
            'account_name' => $account->accountName,
            'domain_id' => $account->externalDomainId,
            'result_type' => ResourceType::StorageVolume->value,
        ], $staff);
    }
}
