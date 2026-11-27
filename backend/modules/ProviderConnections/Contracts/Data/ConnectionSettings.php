<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/**
 * Everything an adapter instance gets for ONE connection. Credentials are decrypted only here, in memory, and are
 * never logged, serialized into jobs or returned to a caller.
 */
final readonly class ConnectionSettings
{
    /**
     * @param  array<string, string>  $credentials
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        public string $connectionId,
        public string $endpointUrl,
        #[\SensitiveParameter] public array $credentials,
        public array $config = [],
    ) {}

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['connectionId' => $this->connectionId, 'endpointUrl' => $this->endpointUrl, 'credentials' => '[redacted]', 'config' => $this->config];
    }
}
