<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Exceptions;

/** The request may have been carried out (timeout after acceptance). Never resubmit: verify by reading the provider's state. */
final class OutcomeUnknown extends ProviderException
{
    public function retryable(): bool
    {
        return false;
    }
}
