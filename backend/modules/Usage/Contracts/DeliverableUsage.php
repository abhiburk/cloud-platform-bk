<?php

declare(strict_types=1);

namespace Modules\Usage\Contracts;

/**
 * A normalised usage fact ready for billing. `quantity` is what to send: the full figure for a first delivery, or for a
 * correction (`correctionOf` set) the signed difference to the last delivered version — corrections add up, and
 * always name the first delivered event (billing engines never chain corrections).
 */
final readonly class DeliverableUsage
{
    /** @param  array<string, scalar|null>  $attributes */
    public function __construct(
        public string $id,
        public string $eventId,
        public int $version,
        public ?string $correctionOf,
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
