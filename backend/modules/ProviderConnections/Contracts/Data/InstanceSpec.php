<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/**
 * A virtual machine to create. Provider-specific choices (service offering, flavour…) come from the technical
 * offering as `providerOptions` (Phase 7); the core never interprets them.
 */
final readonly class InstanceSpec
{
    /**
     * @param  list<string>  $networkExternalIds
     * @param  array<string, scalar|null>  $providerOptions
     */
    public function __construct(
        public string $zoneExternalId,
        public string $name,
        public string $templateExternalId,
        public int $cpuCores,
        public int $memoryMb,
        public ?int $rootDiskGb = null,
        public array $networkExternalIds = [],
        public ?string $accountExternalId = null,
        public array $providerOptions = [],
    ) {}
}
