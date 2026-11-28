<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Infrastructure\CloudStack;

use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\CapabilitySet;
use Modules\ProviderConnections\Contracts\Data\CapabilityState;
use Modules\ProviderConnections\Contracts\Data\ConnectionSettings;
use Modules\ProviderConnections\Contracts\Data\ConnectionTestResult;
use Modules\ProviderConnections\Contracts\Data\FieldDefinition;
use Modules\ProviderConnections\Contracts\Data\InventoryKind;
use Modules\ProviderConnections\Contracts\Data\InventoryPage;
use Modules\ProviderConnections\Contracts\Data\OperationState;
use Modules\ProviderConnections\Contracts\Data\OperationStatus;
use Modules\ProviderConnections\Contracts\Data\ProviderDefinition;
use Modules\ProviderConnections\Contracts\DiscoversInfrastructure;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderRejected;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderUnavailable;
use Modules\ProviderConnections\Contracts\ProviderAdapter;
use Modules\ProviderConnections\Contracts\TracksOperations;

/**
 * Apache CloudStack adapter: API client, connection test, async job tracking (Phase 4), infrastructure discovery
 * (Phase 5). Customer resources, compute, storage, networking and usage arrive with their phases (12, 8, 9, 13) and
 * are reported unsupported until then.
 */
final readonly class CloudStackAdapter implements DiscoversInfrastructure, ProviderAdapter, TracksOperations
{
    /** Oldest supported release (Q-09: current LTS line and the one before it). */
    public const MINIMUM_VERSION = '4.18';

    /** Newest release line this adapter was checked against; newer ones work but are flagged. */
    public const NEWEST_TESTED_VERSION = '4.20';

    private CloudStackClient $client;

    public function __construct(private ConnectionSettings $settings)
    {
        $this->client = new CloudStackClient(
            endpointUrl: rtrim($settings->endpointUrl, '/'),
            apiKey: $settings->credentials['api_key'] ?? '',
            secretKey: $settings->credentials['secret_key'] ?? '',
            limiterKey: 'cloudstack:'.$settings->connectionId,
            timeoutSeconds: self::intSetting($settings->config, 'timeout_seconds', 30),
            connectTimeoutSeconds: 5,
            verifyTls: ($settings->config['verify_tls'] ?? '1') !== '0',
            requestsPerSecond: self::intSetting($settings->config, 'requests_per_second', 10),
        );
    }

    public static function definition(): ProviderDefinition
    {
        return new ProviderDefinition('Apache CloudStack', [
            new FieldDefinition('api_key', 'API key', ['required', 'string', 'max:512'], help: 'An admin or domain-admin user\'s API key (Accounts → Users → Keys).'),
            new FieldDefinition('secret_key', 'Secret key', ['required', 'string', 'max:512'], secret: true),
        ], [
            new FieldDefinition('timeout_seconds', 'Request timeout (seconds)', ['nullable', 'integer', 'min:5', 'max:120'], help: 'Default 30.'),
            new FieldDefinition('requests_per_second', 'Max requests per second', ['nullable', 'integer', 'min:1', 'max:100'], help: 'Our limit towards this CloudStack. Default 10.'),
            new FieldDefinition('verify_tls', 'Verify TLS certificate (1 = yes, 0 = no)', ['nullable', 'in:0,1'], help: 'Only switch off for lab installations with self-signed certificates.'),
        ]);
    }

    /** Authenticated listCapabilities call: proves reachability and keys, and reads the CloudStack version. */
    public function testConnection(): ConnectionTestResult
    {
        $capability = $this->client->query('listCapabilities')['capability'] ?? null;
        $version = is_array($capability) && is_string($capability['cloudstackversion'] ?? null) ? $capability['cloudstackversion'] : null;

        if ($version === null) {
            throw new ProviderUnavailable('CloudStack answered without a version; is this a CloudStack API endpoint?');
        }

        $line = self::releaseLine($version);
        if (version_compare($line, self::MINIMUM_VERSION, '<')) {
            throw new ProviderRejected("CloudStack {$version} is older than the supported minimum ".self::MINIMUM_VERSION.'.');
        }

        $newer = version_compare($line, self::NEWEST_TESTED_VERSION, '>');

        return new ConnectionTestResult($version, "Apache CloudStack {$version}".($newer ? ' (newer than tested; please report issues)' : ''));
    }

    public function detectCapabilities(): CapabilitySet
    {
        return new CapabilitySet(
            new CapabilityState(Capability::AsyncOperations, true),
            new CapabilityState(Capability::DiscoveryTopology, true),
        );
    }

    public function inventoryKinds(): array
    {
        return CloudStackInventory::kinds();
    }

    public function inventory(InventoryKind $kind, ?string $cursor = null): InventoryPage
    {
        return (new CloudStackInventory($this->client))->page($kind, $cursor);
    }

    /** queryAsyncJobResult: jobstatus 0 = in progress, 1 = succeeded, 2 = failed. The job id is kept as is. */
    public function operationStatus(string $providerJobRef): OperationStatus
    {
        $job = $this->client->query('queryAsyncJobResult', ['jobid' => $providerJobRef]);
        $instance = is_string($job['jobinstanceid'] ?? null) ? $job['jobinstanceid'] : null;
        $result = is_array($job['jobresult'] ?? null) ? $job['jobresult'] : [];

        return match ((int) (is_numeric($job['jobstatus'] ?? null) ? $job['jobstatus'] : -1)) {
            0 => new OperationStatus(OperationState::Running, $instance),
            1 => new OperationStatus(OperationState::Succeeded, $instance),
            2 => new OperationStatus(OperationState::Failed, $instance, is_string($result['errortext'] ?? null) ? $result['errortext'] : 'CloudStack job failed.'),
            default => throw new ProviderUnavailable('CloudStack returned an unknown job status.'),
        };
    }

    /** Raw API access for the Phase 5+ capability implementations in this folder. */
    public function client(): CloudStackClient
    {
        return $this->client;
    }

    /** "4.19.1.0" → "4.19" */
    private static function releaseLine(string $version): string
    {
        return implode('.', array_slice(explode('.', $version), 0, 2));
    }

    /** @param  array<string, mixed>  $config */
    private static function intSetting(array $config, string $key, int $default): int
    {
        $value = $config[$key] ?? null;

        return is_numeric($value) ? (int) $value : $default;
    }
}
