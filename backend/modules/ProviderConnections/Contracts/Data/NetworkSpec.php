<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

final readonly class NetworkSpec
{
    /** @param  array<string, scalar|null>  $providerOptions */
    public function __construct(
        public string $zoneExternalId,
        public string $name,
        public ?string $cidr = null,
        public ?string $accountExternalId = null,
        public array $providerOptions = [],
    ) {}
}
