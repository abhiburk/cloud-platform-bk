<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/** What other modules may know about a connection (never credentials or settings). */
final readonly class ConnectionSummary
{
    public function __construct(
        public string $id,
        public string $tenantId,
        public string $name,
        public string $providerType,
        public string $status,
        public bool $acceptsWork,
    ) {}
}
