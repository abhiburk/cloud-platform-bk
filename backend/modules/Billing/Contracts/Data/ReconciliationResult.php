<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

final readonly class ReconciliationResult
{
    /**
     * @param  array<string, int>  $summary  e.g. missing_in_cloudbill, missing_in_platform, status_mismatches
     * @param  list<array<string, mixed>>  $discrepancies  as reported by the billing engine
     */
    public function __construct(
        public array $summary,
        public array $discrepancies,
    ) {}
}
