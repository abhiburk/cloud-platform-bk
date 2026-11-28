<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

final readonly class RegistrationStatus
{
    public function __construct(
        public string $status,
        public ?string $billingReference,
        public ?string $lastError,
        public int $attempts,
    ) {}
}
