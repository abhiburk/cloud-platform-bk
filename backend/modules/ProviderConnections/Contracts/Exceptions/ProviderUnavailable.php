<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Exceptions;

/** Network errors, timeouts or 5xx before the provider accepted the request. Retry with backoff. */
final class ProviderUnavailable extends ProviderException
{
    public function retryable(): bool
    {
        return true;
    }
}
