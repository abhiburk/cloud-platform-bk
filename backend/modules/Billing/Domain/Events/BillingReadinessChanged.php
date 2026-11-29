<?php

declare(strict_types=1);

namespace Modules\Billing\Domain\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Billing's answer about a customer's default billing account changed (readiness or credit decision). */
final class BillingReadinessChanged
{
    use Dispatchable;

    public function __construct(public readonly string $customerId) {}
}
