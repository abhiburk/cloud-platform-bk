<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

/** A prepaid wallet as billing states it (amounts verbatim). */
final readonly class WalletSummary
{
    public function __construct(
        public string $currency,
        public string $status,
        public string $cashBalance,
        public ?string $available,
        public ?string $lowBalanceThreshold,
    ) {}
}
