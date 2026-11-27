<?php

declare(strict_types=1);

namespace Tests\Support\FakeProvider;

use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\CapabilitySet;
use Modules\ProviderConnections\Contracts\Data\CapabilityState;
use Modules\ProviderConnections\Contracts\Data\ConnectionSettings;
use Modules\ProviderConnections\Contracts\Data\ConnectionTestResult;
use Modules\ProviderConnections\Contracts\Data\FieldDefinition;
use Modules\ProviderConnections\Contracts\Data\ProviderDefinition;
use Modules\ProviderConnections\Contracts\ProviderAdapter;

/** TEST-ONLY adapter with no capability interfaces, but it *claims* compute — which must not count. */
final class BasicFakeAdapter implements ProviderAdapter
{
    public function __construct(public readonly ConnectionSettings $settings) {}

    public static function definition(): ProviderDefinition
    {
        return new ProviderDefinition('Basic fake', [new FieldDefinition('token', 'Token', secret: true)]);
    }

    public function testConnection(): ConnectionTestResult
    {
        return new ConnectionTestResult('basic-1');
    }

    public function detectCapabilities(): CapabilitySet
    {
        return new CapabilitySet(new CapabilityState(Capability::ComputeInstances, true));
    }
}
