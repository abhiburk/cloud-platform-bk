<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

use Modules\ProviderConnections\Contracts\Capability;

/** The capabilities a connection reported. Anything not listed is unsupported. */
final readonly class CapabilitySet
{
    /** @var array<string, CapabilityState> */
    public array $states;

    public function __construct(CapabilityState ...$states)
    {
        $byKey = [];
        foreach ($states as $state) {
            $byKey[$state->capability->value] = $state;
        }
        $this->states = $byKey;
    }

    public function supports(Capability $capability): bool
    {
        return ($this->states[$capability->value] ?? null)?->supported === true;
    }

    /** @return array<string, scalar|null> */
    public function constraints(Capability $capability): array
    {
        return isset($this->states[$capability->value]) ? $this->states[$capability->value]->constraints : [];
    }
}
