<?php

declare(strict_types=1);

namespace Modules\Networking\Application;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\OfferingChoice;
use Modules\Catalog\Contracts\OfferingChoices;
use Modules\Inventory\Contracts\InventoryLookup;
use Modules\Inventory\Contracts\ProviderAccountDirectory;
use Modules\Inventory\Contracts\ProviderAccountRef;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\Operations\Contracts\OperationSummary;
use Modules\Operations\Contracts\ResourceActions;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

/**
 * Provider Admin creation of networks, VPCs and public IPs (Phase 9), in the customer's mapped provider account and
 * from published catalog offerings. Customer self-service creation arrives with orders (Phase 10).
 */
final readonly class NetworkProvisioning
{
    public function __construct(
        private ResourceActions $actions,
        private OfferingChoices $offerings,
        private ProviderAccountDirectory $accounts,
        private InventoryLookup $inventory,
        private ResourceDirectory $resources,
    ) {}

    /** A guest network, or a tier of the customer's VPC (then `gateway`/`netmask` are needed by CloudStack). */
    public function createNetwork(string $customerId, string $connectionId, string $zoneItemId, string $offeringId, string $name, ?string $vpcId, ?string $gateway, ?string $netmask, Authorizable $staff): OperationSummary
    {
        $vpc = $vpcId === null ? null : $this->owned($vpcId, ResourceType::Vpc, $customerId, $connectionId, 'vpc_id');
        $offering = $this->offering($vpc === null ? 'network' : 'vpc', $offeringId, $connectionId, $zoneItemId);
        if ($offering->providerItemExternalId === null) {
            throw ValidationException::withMessages(['offering_id' => 'The offering has no network offering on this connection.']);
        }

        return $this->actions->create('network.network.create', NetworkOperationHandler::class, Capability::NetworkNetworks, 'network.manage', $connectionId, [
            ...$this->base($customerId, $connectionId, $zoneItemId, $offering),
            'name' => mb_substr($name, 0, 100),
            'network_offering_id' => $offering->providerItemExternalId,
            'vpc_external_id' => $vpc?->externalId,
            'gateway' => $gateway,
            'netmask' => $netmask,
            'result_type' => ResourceType::Network->value,
        ], $staff);
    }

    public function createVpc(string $customerId, string $connectionId, string $zoneItemId, string $offeringId, string $name, string $cidr, Authorizable $staff): OperationSummary
    {
        if (preg_match('#^(\d{1,3}\.){3}\d{1,3}/\d{1,2}$#', $cidr) !== 1) {
            throw ValidationException::withMessages(['cidr' => 'Enter an IPv4 CIDR block, e.g. 10.10.0.0/16.']);
        }
        $offering = $this->offering('vpc', $offeringId, $connectionId, $zoneItemId);

        return $this->actions->create('network.vpc.create', NetworkOperationHandler::class, Capability::NetworkVpc, 'network.manage', $connectionId, [
            ...$this->base($customerId, $connectionId, $zoneItemId, $offering),
            'name' => mb_substr($name, 0, 100),
            'cidr' => $cidr,
            'result_type' => ResourceType::Vpc->value,
        ], $staff);
    }

    /** For one of the customer's networks or VPCs. */
    public function allocatePublicIp(string $customerId, string $connectionId, string $zoneItemId, string $offeringId, string $targetId, Authorizable $staff): OperationSummary
    {
        $target = $this->resources->find($targetId);
        if ($target === null || ! in_array($target->type, [ResourceType::Network, ResourceType::Vpc], true)) {
            throw ValidationException::withMessages(['target_id' => 'Choose one of the customer\'s networks or VPCs.']);
        }
        $this->owned($targetId, $target->type, $customerId, $connectionId, 'target_id');
        $offering = $this->offering('public_ip', $offeringId, $connectionId, $zoneItemId);

        return $this->actions->create('network.public_ip.allocate', NetworkOperationHandler::class, Capability::NetworkPublicIps, 'network.manage', $connectionId, [
            ...$this->base($customerId, $connectionId, $zoneItemId, $offering),
            'network_external_id' => $target->type === ResourceType::Network ? $target->externalId : null,
            'vpc_external_id' => $target->type === ResourceType::Vpc ? $target->externalId : null,
            'result_type' => ResourceType::PublicIp->value,
        ], $staff);
    }

    /** @return array<string, mixed> */
    private function base(string $customerId, string $connectionId, string $zoneItemId, OfferingChoice $offering): array
    {
        $account = $this->account($customerId, $connectionId);
        $zone = $this->inventory->find($zoneItemId) ?? throw ValidationException::withMessages(['zone_item_id' => 'Unknown location.']);

        return [
            'customer_id' => $customerId,
            'offering_id' => $offering->offeringId,
            'zone_external_id' => $zone->externalId,
            'account_external_id' => $account->externalAccountId,
            'account_name' => $account->accountName,
            'domain_id' => $account->externalDomainId,
        ];
    }

    private function account(string $customerId, string $connectionId): ProviderAccountRef
    {
        return $this->accounts->forCustomer($customerId, $connectionId)
            ?? throw ValidationException::withMessages(['customer_id' => 'The customer has no provider account on this connection; map one first.']);
    }

    private function offering(string $category, string $offeringId, string $connectionId, string $zoneItemId): OfferingChoice
    {
        return $this->offerings->find($category, $offeringId, $connectionId, $zoneItemId)
            ?? throw ValidationException::withMessages(['offering_id' => "Choose a published {$category} offering available at this location."]);
    }

    private function owned(string $id, ResourceType $type, string $customerId, string $connectionId, string $field): ResourceSummary
    {
        $resource = $this->resources->find($id);
        if ($resource === null || $resource->type !== $type || $resource->customerId !== $customerId || $resource->connectionId !== $connectionId) {
            throw ValidationException::withMessages([$field => 'Choose one of the customer\'s resources on this connection.']);
        }

        return $resource;
    }
}
