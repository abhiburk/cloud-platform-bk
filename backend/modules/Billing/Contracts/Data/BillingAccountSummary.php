<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

final readonly class BillingAccountSummary
{
    public function __construct(
        public string $id,
        public string $name,
        public string $currency,
        public string $status,
    ) {}
}
