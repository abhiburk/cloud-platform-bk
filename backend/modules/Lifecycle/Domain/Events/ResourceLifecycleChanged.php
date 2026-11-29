<?php

declare(strict_types=1);

namespace Modules\Lifecycle\Domain\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A lifecycle transition completed (after commit). Public event: billing (14/15), webhooks (20) subscribe. */
final class ResourceLifecycleChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $tenantId,
        public readonly string $resourceId,
        public readonly string $transition,
        public readonly string $from,
        public readonly string $to,
        public readonly string $source,
    ) {}
}
