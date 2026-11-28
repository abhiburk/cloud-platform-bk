<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts;

/** How to preauthorise (ADR-0011). `wallet_hold` stays disabled until Q-10 is answered. */
enum PreauthorizationMode: string
{
    case PriceCheck = 'price_check';
    case CreditCheck = 'credit_check';
    case WalletHold = 'wallet_hold';

    public function enabled(): bool
    {
        return $this !== self::WalletHold;
    }
}
