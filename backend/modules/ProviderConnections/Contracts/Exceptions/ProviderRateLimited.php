<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Exceptions;

/** The provider (or our own per-connection limiter) refused the request for now. Retry after $retryAfterSeconds. */
final class ProviderRateLimited extends ProviderException
{
    public function __construct(string $message, public readonly int $retryAfterSeconds = 1)
    {
        parent::__construct($message);
    }

    public function retryable(): bool
    {
        return true;
    }
}
