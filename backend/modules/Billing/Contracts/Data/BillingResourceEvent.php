<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

use Carbon\CarbonImmutable;

/** A lifecycle change of a registered resource; `occurredAt` is when it happened, not when it is sent. */
final readonly class BillingResourceEvent
{
    /** @param  string  $type  suspended|resumed|terminated */
    public function __construct(
        public string $eventId,
        public string $type,
        public string $resourceType,
        public string $resourceId,
        public CarbonImmutable $occurredAt,
    ) {}
}
