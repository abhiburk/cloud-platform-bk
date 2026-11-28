<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/** The tenant's default billing workflow (ADR-0011, ADR-0024). */
interface BillingSettingsStore
{
    /** @return array{default_policy: string, default_preauthorization_mode: string} */
    public function current(): array;

    public function save(string $policy, string $mode, ?Authenticatable $actor): void;
}
