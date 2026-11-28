<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts;

/** A customer's explicitly mapped provider account on one connection (Phase 6). */
final readonly class ProviderAccountRef
{
    public function __construct(
        public string $customerId,
        public string $connectionId,
        public string $externalAccountId,
        public ?string $externalDomainId,
        public string $accountName,
    ) {}
}
