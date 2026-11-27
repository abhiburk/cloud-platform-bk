<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/** A region of one connection. `synthetic` when the provider has no regions and the adapter made one up. */
final readonly class RegionData
{
    public function __construct(
        public string $externalId,
        public string $name,
        public bool $synthetic = false,
    ) {}
}
