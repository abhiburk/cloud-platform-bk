<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

use Carbon\CarbonImmutable;

/**
 * A technical usage fact (docs/CLOUDBILL_INTEGRATION.md §6). Quantity is a decimal string, never a float; the CMP
 * never prices it — CloudBill rates it.
 */
final readonly class UsageRecord
{
    /** @param  array<string, scalar|null>  $attributes */
    public function __construct(
        public ResourceType $resourceType,
        public string $resourceExternalId,
        public string $meter,
        public string $quantity,
        public CarbonImmutable $periodStart,
        public CarbonImmutable $periodEnd,
        public array $attributes = [],
    ) {}
}
