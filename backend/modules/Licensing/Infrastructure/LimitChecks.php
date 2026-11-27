<?php

declare(strict_types=1);

namespace Modules\Licensing\Infrastructure;

use Modules\Licensing\Domain\EntitlementLimitReached;

/** Shared limit arithmetic for Entitlements implementations. */
trait LimitChecks
{
    public function ensureWithinLimit(string $name, int $current, int $adding = 1): void
    {
        $limit = $this->limit($name);

        if ($limit !== null && $current + $adding > $limit) {
            throw EntitlementLimitReached::for($name, $limit);
        }
    }
}
