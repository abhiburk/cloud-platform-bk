<?php

declare(strict_types=1);

namespace Modules\Licensing\Infrastructure;

use Modules\Licensing\Contracts\Entitlements;

/**
 * DEVELOPMENT LICENCE — everything allowed, no limits. Bound only outside production when
 * CLOUD_PLATFORM_LICENSING_DRIVER=development (LicensingServiceProvider).
 *
 * shortcut: no real licence yet, replaced by the signed-entitlement client in Phase 22 (ADR-0016).
 */
final class DevelopmentEntitlements implements Entitlements
{
    use LimitChecks;

    public function allows(string $feature): bool
    {
        return true;
    }

    public function limit(string $name): ?int
    {
        return null;
    }
}
