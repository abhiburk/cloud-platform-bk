<?php

declare(strict_types=1);

namespace Modules\Licensing\Infrastructure;

use Modules\Licensing\Contracts\Entitlements;

/**
 * No licence: nothing new may be added (limits are 0, features off). Existing data and workloads keep working,
 * as after an expired grace period (ADR-0016). Used in production until Phase 22 provides licence activation.
 */
final class UnlicensedEntitlements implements Entitlements
{
    use LimitChecks;

    public function allows(string $feature): bool
    {
        return false;
    }

    public function limit(string $name): int
    {
        return 0;
    }
}
