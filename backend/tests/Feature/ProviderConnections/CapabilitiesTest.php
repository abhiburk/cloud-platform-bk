<?php

declare(strict_types=1);

use Modules\ProviderConnections\Application\ProviderConnections;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Exceptions\CapabilityNotSupported;
use Modules\ProviderConnections\Contracts\ManagesCompute;
use Modules\ProviderConnections\Contracts\ManagesNetworking;
use Modules\ProviderConnections\Contracts\ProviderAdapters;
use Modules\ProviderConnections\Domain\Models\ConnectionCapability;
use Modules\Shared\Http\Problems\ProblemDetailsRenderer;
use Tests\Support\Fixtures;
use Tests\Support\ProviderFixtures;

/*
| Capability support is explicit, per connection, and backed by code (docs/PROVIDER_ADAPTERS.md §3).
*/

beforeEach(fn () => ProviderFixtures::install());

it('records every capability per connection: supported, unsupported, with constraints', function (): void {
    $connection = ProviderFixtures::connection($this->tenant);
    $states = ConnectionCapability::query()->where('connection_id', $connection->id)->get()->keyBy(fn ($c) => $c->capability->value);

    expect($states)->toHaveCount(count(Capability::cases()))
        ->and($states['compute.instances']->supported)->toBeTrue()
        ->and($states['compute.resize']->constraints)->toBe(['requires_stopped' => true])
        ->and($states['network.firewall']->supported)->toBeFalse()
        ->and($states['usage.records']->supported)->toBeFalse();
});

it('hands out an adapter narrowed to a supported capability', function (): void {
    $connection = ProviderFixtures::connection($this->tenant);

    expect(app(ProviderAdapters::class)->withCapability($connection->id, Capability::ComputeInstances, ManagesCompute::class))
        ->toBeInstanceOf(ManagesCompute::class);
});

it('refuses unsupported capabilities with a stable error code', function (): void {
    $connection = ProviderFixtures::connection($this->tenant);

    expect(fn () => app(ProviderAdapters::class)->withCapability($connection->id, Capability::NetworkFirewall, ManagesNetworking::class))
        ->toThrow(CapabilityNotSupported::class);

    $problem = (new ProblemDetailsRenderer)->render(CapabilityNotSupported::for(Capability::NetworkFirewall, 'Mumbai'));
    expect($problem->getStatusCode())->toBe(422)->and($problem->getData(true)['code'])->toBe('capability_not_supported');
});

it('ignores capability claims the adapter has no code for', function (): void {
    $connection = Fixtures::as($this->tenant, fn () => app(ProviderConnections::class)->create('basic', 'Basic', 'https://basic.test', ['token' => 't']));

    expect(ConnectionCapability::query()->where('connection_id', $connection->id)->where('capability', 'compute.instances')->value('supported'))->toBeFalse()
        ->and(fn () => app(ProviderAdapters::class)->withCapability($connection->id, Capability::ComputeInstances, ManagesCompute::class))->toThrow(CapabilityNotSupported::class);
});

it('refuses a disabled connection even for supported capabilities', function (): void {
    $connection = ProviderFixtures::connection($this->tenant);
    app(ProviderConnections::class)->setEnabled($connection, false);

    expect(fn () => app(ProviderAdapters::class)->withCapability($connection->id, Capability::ComputeInstances, ManagesCompute::class))
        ->toThrow(CapabilityNotSupported::class);
});

it('reports capabilities separately per connection', function (): void {
    $fake = ProviderFixtures::connection($this->tenant, 'Fake');
    $basic = Fixtures::as($this->tenant, fn () => app(ProviderConnections::class)->create('basic', 'Basic', 'https://basic.test', ['token' => 't']));

    $supported = fn ($c) => ConnectionCapability::query()->where('connection_id', $c->id)->where('supported', true)->pluck('capability')->map->value->sort()->values()->all();

    expect($supported($fake))->toBe(['compute.instances', 'compute.provision', 'compute.recover', 'compute.resize', 'discovery.resources', 'discovery.topology', 'network.networks', 'network.public_ips', 'network.vpc', 'operations.async', 'storage.backups', 'storage.snapshots', 'storage.volumes'])
        ->and($supported($basic))->toBe([]);
});
