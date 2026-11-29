<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

/** An invoice as billing states it; amounts are billing's decimal strings, shown verbatim, never computed here. */
final readonly class InvoiceSummary
{
    public function __construct(
        public string $id,
        public ?string $number,
        public string $status,
        public ?string $billingAccountId,
        public string $currency,
        public ?string $issueDate,
        public ?string $dueDate,
        public string $total,
        public string $amountDue,
    ) {}
}
