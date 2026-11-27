<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/** A zone of one connection, inside one of its regions. */
final readonly class ZoneData
{
    /** @param  array<string, scalar|null>  $attributes  provider details, for display and diagnostics only */
    public function __construct(
        public string $externalId,
        public string $name,
        public string $regionExternalId,
        public bool $available = true,
        public array $attributes = [],
    ) {}
}
