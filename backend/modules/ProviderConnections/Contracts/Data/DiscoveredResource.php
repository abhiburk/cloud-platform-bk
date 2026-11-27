<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/** A resource as the provider reports it, normalised. */
final readonly class DiscoveredResource
{
    /** @param  array<string, scalar|null>  $attributes  provider details, for display and diagnostics only */
    public function __construct(
        public ResourceType $type,
        public string $externalId,
        public string $name,
        public ResourceState $state,
        public ?string $zoneExternalId = null,
        public ?string $accountExternalId = null,
        public array $attributes = [],
    ) {}
}
