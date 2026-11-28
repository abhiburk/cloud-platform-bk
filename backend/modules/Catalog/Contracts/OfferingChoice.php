<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

/** A published offering valid on one connection/location, with the provider item that realises it. */
final readonly class OfferingChoice
{
    public function __construct(
        public string $offeringId,
        public string $offeringName,
        public ?int $cpuCores,
        public ?int $memoryMb,
        public ?int $sizeGb,
        public ?string $providerItemExternalId,
        public string $zoneItemId,
        /** @var array<string, mixed> the provider item's details (e.g. customizable size) */
        public array $providerItemAttributes = [],
        public ?int $rootDiskGb = null,
        public string $category = '',
        public ?string $billingPolicy = null,
        public ?string $preauthorizationMode = null,
        public ?string $billingServiceCode = null,
        public ?string $billingOfferingCode = null,
    ) {}
}
