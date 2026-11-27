<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Exceptions;

/** The provider refused the request (quota, invalid specification…). The message says why. */
final class ProviderRejected extends ProviderException
{
    public function retryable(): bool
    {
        return false;
    }
}
