<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/** A successful connection test. Failures are reported by throwing a standard provider exception. */
final readonly class ConnectionTestResult
{
    public function __construct(
        public ?string $providerVersion = null,
        public ?string $message = null,
    ) {}
}
