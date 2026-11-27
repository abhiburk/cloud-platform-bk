<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Exceptions;

use RuntimeException;

/**
 * Base of the standard provider errors (docs/PROVIDER_ADAPTERS.md §4). Adapters translate every provider-specific
 * failure into one of the subclasses; messages are safe to show to staff (no credentials, no raw responses).
 */
abstract class ProviderException extends RuntimeException
{
    /** Whether repeating the same request later may succeed. */
    abstract public function retryable(): bool;
}
