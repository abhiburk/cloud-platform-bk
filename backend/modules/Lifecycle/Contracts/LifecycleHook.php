<?php

declare(strict_types=1);

namespace Modules\Lifecycle\Contracts;

use Modules\Inventory\Contracts\ResourceSummary;

/**
 * Automation hook around lifecycle transitions (Phase 11). Registered by modules or the installation
 * (`cloud-platform.lifecycle.hooks`). `before` may veto with a reason; `after` reacts to completed transitions.
 * Hooks must be fast and idempotent; anything external belongs on the outbox.
 */
interface LifecycleHook
{
    public function before(LifecycleTransition $transition, ResourceSummary $resource, string $source): ?string;

    public function after(LifecycleTransition $transition, ResourceSummary $resource, string $source): void;
}
