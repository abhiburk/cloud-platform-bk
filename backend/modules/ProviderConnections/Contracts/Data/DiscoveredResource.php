<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/** A resource as the provider reports it, normalised. */
final readonly class DiscoveredResource
{
    /**
     * @param  array<string, scalar|null>  $attributes  provider details, for display and diagnostics only
     * @param  ResourceType|null  $parentType  what the resource belongs to or is attached to (volume → instance,
     *                                         snapshot → volume, rule → public IP, NIC → instance, tier → VPC…)
     */
    public function __construct(
        public ResourceType $type,
        public string $externalId,
        public string $name,
        public ResourceState $state,
        public ?string $zoneExternalId = null,
        public ?string $accountExternalId = null,
        public array $attributes = [],
        public ?ResourceType $parentType = null,
        public ?string $parentExternalId = null,
    ) {}
}
