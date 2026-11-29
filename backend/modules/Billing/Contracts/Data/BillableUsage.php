<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

use Carbon\CarbonImmutable;

/** One usage fact in the billing engine's meter; a correction carries a signed quantity and the event it corrects. */
final readonly class BillableUsage
{
    /** @param  array<string, scalar|null>  $properties */
    public function __construct(
        public string $eventId,
        public string $meter,
        public string $quantity,
        public CarbonImmutable $occurredAt,
        public string $resourceType,
        public string $resourceId,
        public ?string $correctionOf,
        public array $properties,
    ) {}
}
