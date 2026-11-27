<?php

declare(strict_types=1);

namespace Modules\Licensing\Contracts;

use Modules\Licensing\Domain\EntitlementLimitReached;

/**
 * The single licence gate (ADR-0016, roadmap P-3). Business code asks this interface; nothing else knows about
 * licences or the licensing control plane. It only gates *new* things: running workloads are never stopped by it.
 */
interface Entitlements
{
    public function allows(string $feature): bool;

    /** Maximum for a limit (e.g. "users", "provider_connections"), or null when unlimited. */
    public function limit(string $name): ?int;

    /**
     * @throws EntitlementLimitReached when $current + $adding would exceed the limit
     */
    public function ensureWithinLimit(string $name, int $current, int $adding = 1): void;
}
