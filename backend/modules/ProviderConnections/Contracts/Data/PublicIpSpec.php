<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

final readonly class PublicIpSpec
{
    public function __construct(
        public string $zoneExternalId,
        public ?string $networkExternalId = null,
        public ?string $accountExternalId = null,
        public ?string $vpcExternalId = null,
        /** @var array<string, scalar|null> */
        public array $providerOptions = [],
    ) {}
}
