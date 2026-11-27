<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

use Modules\ProviderConnections\Contracts\Capability;

/** Whether one capability is supported on a connection, with its limits (e.g. ['requires_stopped' => true]). */
final readonly class CapabilityState
{
    /** @param  array<string, scalar|null>  $constraints */
    public function __construct(
        public Capability $capability,
        public bool $supported,
        public array $constraints = [],
    ) {}
}
