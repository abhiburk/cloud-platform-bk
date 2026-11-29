<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

final readonly class BillingHealth
{
    /** @param  string  $status  ok|degraded|unhealthy|unknown|unreachable|not_configured */
    public function __construct(
        public string $status,
        public string $message,
        public ?string $integrationId = null,
    ) {}
}
