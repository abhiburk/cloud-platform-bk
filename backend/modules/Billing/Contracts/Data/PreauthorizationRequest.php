<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

use Modules\Billing\Contracts\PreauthorizationMode;

/** [Provisional until Phase 14] What billing is asked before provisioning. The order id is the idempotency key. */
final readonly class PreauthorizationRequest
{
    /** @param  array<string, int|string|null>  $spec  technical quantities (vCPU, memory, size…) */
    public function __construct(
        public string $orderId,
        public string $customerId,
        public PreauthorizationMode $mode,
        public ?string $serviceCode,
        public ?string $offeringCode,
        public array $spec,
    ) {}
}
