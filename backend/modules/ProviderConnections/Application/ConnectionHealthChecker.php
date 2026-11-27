<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Application;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\CapabilitySet;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderAuthFailed;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderUnavailable;
use Modules\ProviderConnections\Contracts\ProviderAdapter;
use Modules\ProviderConnections\Domain\ConnectionStatus;
use Modules\ProviderConnections\Domain\Models\ConnectionCapability;
use Modules\ProviderConnections\Domain\Models\ConnectionHealthCheck;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Modules\ProviderConnections\Infrastructure\ConfigProviderRegistry;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Health of ONE connection (docs/PROVIDER_ADAPTERS.md §5). Every connection is checked on its own; a failing
 * connection never changes another's status.
 *
 *  - success → active, failures reset, capabilities re-detected;
 *  - credentials rejected → auth_failed (no point retrying until staff fix them);
 *  - unavailable / errors → degraded, then unreachable after `unreachable_after` consecutive failures (circuit open).
 */
final readonly class ConnectionHealthChecker
{
    public function __construct(private ConfigProviderRegistry $registry, private LoggerInterface $logger) {}

    public function check(ProviderConnection $connection): ConnectionHealthCheck
    {
        $started = hrtime(true);

        try {
            $adapter = $this->registry->adapterFor($connection);
            $result = $adapter->testConnection();
            $capabilities = $adapter->detectCapabilities();
        } catch (Throwable $exception) {
            return $this->recordFailure($connection, $exception, $this->elapsedMs($started));
        }

        return DB::transaction(function () use ($connection, $adapter, $capabilities, $result, $started): ConnectionHealthCheck {
            $this->storeCapabilities($connection, $adapter, $capabilities);
            $connection->forceFill([
                'status' => ConnectionStatus::Active,
                'status_message' => null,
                'consecutive_failures' => 0,
                'last_checked_at' => Date::now(),
                'last_healthy_at' => Date::now(),
                'provider_version' => $result->providerVersion,
            ])->save();

            return $this->history($connection, 'ok', $this->elapsedMs($started), $result->providerVersion, $result->message);
        });
    }

    private function recordFailure(ProviderConnection $connection, Throwable $exception, int $latencyMs): ConnectionHealthCheck
    {
        // Provider exceptions carry staff-safe messages; anything else is logged, never shown.
        $message = $exception instanceof ProviderException ? Str::limit($exception->getMessage(), 480) : 'Unexpected error while checking the connection.';
        if (! $exception instanceof ProviderException) {
            $this->logger->error('Connection health check failed unexpectedly', ['connection_id' => $connection->id, 'exception' => $exception]);
        }

        $failures = $connection->consecutive_failures + 1;
        $status = match (true) {
            $exception instanceof ProviderAuthFailed => ConnectionStatus::AuthFailed,
            $failures >= config()->integer('cloud-platform.connections.unreachable_after', 3) => ConnectionStatus::Unreachable,
            default => ConnectionStatus::Degraded,
        };
        $outcome = match (true) {
            $exception instanceof ProviderAuthFailed => 'auth_failed',
            $exception instanceof ProviderUnavailable => 'unavailable',
            default => 'error',
        };

        return DB::transaction(function () use ($connection, $status, $failures, $message, $outcome, $latencyMs): ConnectionHealthCheck {
            $connection->forceFill([
                'status' => $status,
                'status_message' => $message,
                'consecutive_failures' => $failures,
                'last_checked_at' => Date::now(),
            ])->save();

            return $this->history($connection, $outcome, $latencyMs, null, $message);
        });
    }

    /** A capability counts as supported only if the adapter also implements its interface. */
    private function storeCapabilities(ProviderConnection $connection, ProviderAdapter $adapter, CapabilitySet $capabilities): void
    {
        foreach (Capability::cases() as $capability) {
            $interface = $capability->requiredInterface();

            ConnectionCapability::query()->updateOrCreate(
                ['connection_id' => $connection->id, 'capability' => $capability->value],
                [
                    'supported' => $capabilities->supports($capability) && $adapter instanceof $interface,
                    'constraints' => $capabilities->constraints($capability),
                    'detected_at' => Date::now(),
                ],
            );
        }
    }

    private function history(ProviderConnection $connection, string $outcome, int $latencyMs, ?string $version, ?string $message): ConnectionHealthCheck
    {
        return ConnectionHealthCheck::query()->create([
            'connection_id' => $connection->id,
            'outcome' => $outcome,
            'latency_ms' => $latencyMs,
            'provider_version' => $version,
            'message' => $message,
            'checked_at' => Date::now(),
        ]);
    }

    private function elapsedMs(int|float $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }
}
