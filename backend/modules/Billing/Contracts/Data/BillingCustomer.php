<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

final readonly class BillingCustomer
{
    /** @param  list<string>  $externalReferences  what the billing engine holds as external ids */
    public function __construct(
        public string $id,
        public string $name,
        public string $status,
        public array $externalReferences,
    ) {}
}
