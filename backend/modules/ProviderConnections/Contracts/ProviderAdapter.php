<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts;

use Modules\ProviderConnections\Contracts\Data\CapabilitySet;
use Modules\ProviderConnections\Contracts\Data\ConnectionSettings;
use Modules\ProviderConnections\Contracts\Data\ConnectionTestResult;
use Modules\ProviderConnections\Contracts\Data\ProviderDefinition;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;

/**
 * Every provider adapter (ADR-0006). One instance serves ONE connection: it is constructed with that connection's
 * settings, so connections of the same type never share endpoint, credentials or state.
 *
 * What else an adapter can do is declared by implementing the capability interfaces (DiscoversInfrastructure,
 * ManagesCompute, …) and reporting them in detectCapabilities(). Every failure is a ProviderException subclass.
 */
interface ProviderAdapter
{
    public function __construct(ConnectionSettings $settings);

    /** Label and the credential / configuration fields a connection of this type needs. */
    public static function definition(): ProviderDefinition;

    /** Reachability, authentication and version. @throws ProviderException */
    public function testConnection(): ConnectionTestResult;

    /** @throws ProviderException */
    public function detectCapabilities(): CapabilitySet;
}
