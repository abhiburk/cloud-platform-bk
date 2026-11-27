<?php

declare(strict_types=1);

namespace Tests\Support;

use Modules\Platform\Domain\Models\Tenant;
use Modules\ProviderConnections\Application\ProviderConnections;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Tests\Support\FakeProvider\BasicFakeAdapter;
use Tests\Support\FakeProvider\FakeProviderAdapter;

/** Registers the test-only provider types and creates connections through the real service. */
final class ProviderFixtures
{
    public static function install(): void
    {
        FakeProviderAdapter::reset();
        config(['cloud-platform.providers' => ['fake' => FakeProviderAdapter::class, 'basic' => BasicFakeAdapter::class]]);
    }

    public static function connection(Tenant $tenant, string $name = 'Fake Mumbai', string $endpoint = 'https://mumbai.fake.test/api', string $secret = 's3cr3t-mumbai'): ProviderConnection
    {
        return Fixtures::as($tenant, static fn (): ProviderConnection => app(ProviderConnections::class)
            ->create('fake', $name, $endpoint, ['api_key' => 'key-'.$name, 'secret_key' => $secret], ['zone_prefix' => $name.' ']));
    }
}
