<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Exceptions;

/** The resource does not exist on the provider (any more). */
final class ProviderNotFound extends ProviderException
{
    public function retryable(): bool
    {
        return false;
    }
}
