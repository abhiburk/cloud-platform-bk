<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

final readonly class BillingOffering
{
    public function __construct(
        public string $code,
        public string $status,
        public bool $available,
    ) {}
}
