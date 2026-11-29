<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

use Carbon\CarbonImmutable;

/**
 * A technical usage fact as the provider reported it, mapped onto a canonical meter (docs/CLOUDBILL_INTEGRATION.md §6).
 * Quantity is a decimal string in the meter's unit, never a float; the CMP never prices it — CloudBill rates it.
 * `raw` is the provider's original record (kept verbatim for traceability); `sourceKey` identifies that record at the
 * provider so it is stored once. `meter` is null for provider usage we do not map (kept raw, not normalised).
 */
final readonly class UsageRecord
{
    /**
     * @param  array<string, scalar|null>  $attributes  dimensions (offering, template, cpu, memory…)
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public ?ResourceType $resourceType,
        public string $resourceExternalId,
        public ?UsageMeter $meter,
        public string $quantity,
        public CarbonImmutable $periodStart,
        public CarbonImmutable $periodEnd,
        public array $attributes = [],
        public string $sourceKey = '',
        public array $raw = [],
        public ?string $accountExternalId = null,
    ) {}
}
