<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Exceptions;

use RuntimeException;

/** Billing answered no (unknown customer, no price, invalid event…): retrying the same call does not help. */
final class BillingRefused extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $reason = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
