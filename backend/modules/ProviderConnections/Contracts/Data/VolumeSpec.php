<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

final readonly class VolumeSpec
{
    /** @param  array<string, scalar|null>  $providerOptions */
    public function __construct(
        public string $zoneExternalId,
        public string $name,
        public int $sizeGb,
        public ?string $accountExternalId = null,
        public array $providerOptions = [],
    ) {}
}
