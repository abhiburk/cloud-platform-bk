<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

final readonly class ResizeSpec
{
    /** @param  array<string, scalar|null>  $providerOptions */
    public function __construct(
        public int $cpuCores,
        public int $memoryMb,
        public array $providerOptions = [],
    ) {}
}
