<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

/** A compute offering's size on one connection: what to resize to and the provider item that realises it. */
final readonly class ComputeSize
{
    public function __construct(
        public string $offeringId,
        public string $offeringName,
        public int $cpuCores,
        public int $memoryMb,
        public string $providerItemExternalId,
    ) {}
}
