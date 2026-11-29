<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

final readonly class UsageDeliveryResult
{
    /** @param  array<string, string>  $rejected  event id => reason */
    public function __construct(
        public ?string $batchReference,
        public int $accepted,
        public int $duplicate,
        public array $rejected,
    ) {}
}
