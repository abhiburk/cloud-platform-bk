<?php

declare(strict_types=1);

namespace Modules\Operations\Contracts\Provisioning;

use Modules\Inventory\Contracts\ProviderAccountRef;

/**
 * Everything a provisioner needs to plan a new resource: who, where (connection + zone, already validated), which
 * offering (with its provider item) and the order's parameters. `reference` is the order id: it names the provider
 * resource so an unknown outcome can be matched back without creating a duplicate.
 */
final readonly class ProvisioningRequest
{
    /**
     * @param  array<string, mixed>  $providerItemAttributes
     * @param  array<string, mixed>  $parameters
     */
    public function __construct(
        public string $reference,
        public string $customerId,
        public string $connectionId,
        public string $zoneItemId,
        public string $zoneExternalId,
        public string $name,
        public ProviderAccountRef $account,
        public string $offeringId,
        public ?int $cpuCores,
        public ?int $memoryMb,
        public ?int $rootDiskGb,
        public ?int $sizeGb,
        public ?string $providerItemExternalId,
        public array $providerItemAttributes,
        public array $parameters,
    ) {}
}
