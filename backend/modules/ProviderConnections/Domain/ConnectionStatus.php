<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Domain;

/**
 * pending → active (healthy) → degraded (recent failure) → unreachable (repeated failures: circuit open);
 * auth_failed when credentials are rejected; disabled by staff. Never deletes resources (docs/PROVIDER_ADAPTERS.md §5).
 */
enum ConnectionStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Degraded = 'degraded';
    case Unreachable = 'unreachable';
    case AuthFailed = 'auth_failed';
    case Disabled = 'disabled';

    /** Whether work may be sent to the provider (unreachable and auth_failed wait for a successful health check). */
    public function acceptsWork(): bool
    {
        return $this === self::Active || $this === self::Degraded;
    }
}
