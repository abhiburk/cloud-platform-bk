<?php

declare(strict_types=1);

namespace Modules\Usage\Contracts;

/** A normalised usage fact ready for billing (Phase 14 maps it to the confirmed CloudBill usage contract). */
final readonly class DeliverableUsage
{
    /** @param  array<string, scalar|null>  $attributes */
    public function __construct(
        public string $id,
        public string $eventId,
        public int $version,
        public ?string $supersedesEventId,
        public string $resourceId,
        public string $resourceType,
        public string $customerId,
        public string $meter,
        public string $unit,
        public string $quantity,
        public string $periodStart,
        public string $periodEnd,
        public array $attributes,
    ) {}
}
