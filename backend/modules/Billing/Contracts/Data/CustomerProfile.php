<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

/** What billing needs to create a customer; `customerId` (CMP UUID) becomes its external id. */
final readonly class CustomerProfile
{
    /** @param  string  $type  company|individual */
    public function __construct(
        public string $customerId,
        public string $type,
        public string $legalName,
        public string $displayName,
        public ?string $email,
        public ?string $phone,
        public string $countryCode,
    ) {}
}
