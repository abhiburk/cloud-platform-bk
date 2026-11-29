<?php

declare(strict_types=1);

namespace Modules\Billing\Domain\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A verified webhook named a directive; the executor fetches its current state from billing before acting. */
final class EnforcementDirectiveReceived
{
    use Dispatchable;

    public function __construct(public readonly string $tenantId, public readonly string $directiveId) {}
}
