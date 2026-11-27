<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Exceptions;

/** The provider rejected the connection's credentials. Retrying cannot help until they are fixed. */
final class ProviderAuthFailed extends ProviderException
{
    public function retryable(): bool
    {
        return false;
    }
}
