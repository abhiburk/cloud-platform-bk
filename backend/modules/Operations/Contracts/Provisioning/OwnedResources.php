<?php

declare(strict_types=1);

namespace Modules\Operations\Contracts\Provisioning;

use Illuminate\Validation\ValidationException;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

/** Helpers for provisioners: a resource an order refers to must be the customer's, on the same connection and zone. */
final class OwnedResources
{
    /** @param  list<ResourceType>  $types */
    public static function require(ProvisioningRequest $request, mixed $id, array $types, string $field, bool $sameZone = true): ResourceSummary
    {
        $resource = is_string($id) ? app(ResourceDirectory::class)->find($id) : null;
        if ($resource === null || ! in_array($resource->type, $types, true) || $resource->customerId !== $request->customerId
            || $resource->connectionId !== $request->connectionId || $resource->state === ResourceState::Deleted
            || ($sameZone && $resource->zoneItemId !== null && $resource->zoneItemId !== $request->zoneItemId)) {
            throw ValidationException::withMessages([$field => 'Choose one of your resources at this location.']);
        }

        return $resource;
    }

    /**
     * Request fields every create needs: owner account, zone, and what to match an unknown outcome by.
     *
     * @param  array<string, scalar>  $match
     * @return array<string, mixed>
     */
    public static function base(ProvisioningRequest $request, string $resultType, array $match): array
    {
        return [
            'order_id' => $request->reference,
            'customer_id' => $request->customerId,
            'offering_id' => $request->offeringId,
            'zone_external_id' => $request->zoneExternalId,
            'account_external_id' => $request->account->externalAccountId,
            'account_name' => $request->account->accountName,
            'domain_id' => $request->account->externalDomainId,
            'result_type' => $resultType,
            'result_match' => $match,
        ];
    }
}
