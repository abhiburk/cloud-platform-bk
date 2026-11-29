<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Modules\Licensing\Contracts\Entitlements;
use Modules\Licensing\Domain\EntitlementLimitReached;
use Modules\Licensing\Infrastructure\UnlicensedEntitlements;
use Modules\ProviderConnections\Application\ProviderConnections;
use Modules\ProviderConnections\Contracts\ProviderAdapters;
use Modules\ProviderConnections\Domain\ConnectionStatus;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Modules\Shared\Infrastructure\Audit\AuditLog;
use Tests\Support\FakeProvider\FakeProviderAdapter;
use Tests\Support\Fixtures;
use Tests\Support\ProviderFixtures;

/*
| Multiple independent connections per tenant, several of the same type (docs/PROVIDER_ADAPTERS.md §1–2).
*/

beforeEach(fn () => ProviderFixtures::install());

it('creates several connections of the same type, each with its own endpoint, credentials and settings', function (): void {
    $mumbai = ProviderFixtures::connection($this->tenant, 'CloudStack Mumbai', 'https://mumbai.fake.test/api', 'secret-m');
    $pune = ProviderFixtures::connection($this->tenant, 'CloudStack Pune', 'https://pune.fake.test/api', 'secret-p');
    $nagpur = ProviderFixtures::connection($this->tenant, 'CloudStack Nagpur', 'https://nagpur.fake.test/api', 'secret-n');

    expect(ProviderConnection::query()->where('provider_type', 'fake')->count())->toBe(3);

    $adapters = app(ProviderAdapters::class);
    foreach ([[$mumbai, 'secret-m'], [$pune, 'secret-p'], [$nagpur, 'secret-n']] as [$connection, $secret]) {
        $adapter = $adapters->forConnection($connection->id);
        expect($adapter)->toBeInstanceOf(FakeProviderAdapter::class)
            ->and($adapter->settings->connectionId)->toBe($connection->id)
            ->and($adapter->settings->endpointUrl)->toBe($connection->endpoint_url)
            ->and($adapter->settings->credentials['secret_key'])->toBe($secret)
            ->and($adapter->settings->config['zone_prefix'])->toBe($connection->name.' ');
    }
});

it('lists the installed provider types from configuration', function (): void {
    expect(array_keys(app(ProviderAdapters::class)->types()))->toBe(['fake', 'basic'])
        ->and(app(ProviderAdapters::class)->types()['fake']->label)->toBe('Fake cloud');

    config(['cloud-platform.providers' => []]);
    expect(app(ProviderAdapters::class)->types())->toBe([]);
});

it('runs the first health check when a connection is created', function (): void {
    $connection = ProviderFixtures::connection($this->tenant);

    expect($connection->refresh()->status)->toBe(ConnectionStatus::Active)
        ->and($connection->provider_version)->toBe('fake-1.0');
});

it('validates type, name, endpoint, credentials and settings against the provider definition', function (array $input, string $field): void {
    $base = ['type' => 'fake', 'name' => 'Ok', 'endpoint' => 'https://ok.test', 'credentials' => ['api_key' => 'k', 'secret_key' => 's'], 'config' => []];
    $data = array_replace($base, $input);

    try {
        app(ProviderConnections::class)->create($data['type'], $data['name'], $data['endpoint'], $data['credentials'], $data['config']);
        $this->fail('Expected a validation error');
    } catch (ValidationException $exception) {
        expect(array_keys($exception->errors()))->toContain($field);
    }
})->with([
    'unknown type' => [['type' => 'openstack'], 'provider_type'],
    'missing name' => [['name' => ''], 'name'],
    'not a URL' => [['endpoint' => 'mumbai'], 'endpoint_url'],
    'missing credential' => [['credentials' => ['api_key' => 'k']], 'credentials.secret_key'],
    'bad setting' => [['config' => ['zone_prefix' => str_repeat('x', 50)]], 'config.zone_prefix'],
]);

it('keeps only the fields the provider type defines', function (): void {
    $connection = Fixtures::as($this->tenant, fn () => app(ProviderConnections::class)
        ->create('fake', 'Extra', 'https://extra.test', ['api_key' => 'k', 'secret_key' => 's', 'injected' => 'x'], ['zone_prefix' => 'a', 'other' => 'y']));

    expect(array_keys($connection->refresh()->credentials))->toBe(['api_key', 'secret_key'])
        ->and($connection->config)->toBe(['zone_prefix' => 'a']);
});

it('refuses duplicate names within a tenant, case-insensitively, but allows them across tenants', function (): void {
    ProviderFixtures::connection($this->tenant, 'Mumbai');

    expect(fn () => ProviderFixtures::connection($this->tenant, 'MUMBAI'))->toThrow(ValidationException::class);

    expect(ProviderFixtures::connection(Fixtures::tenant('other.test', 'Other'), 'Mumbai')->name)->toBe('Mumbai');
});

it('isolates connections between tenants', function (): void {
    $foreign = ProviderFixtures::connection(Fixtures::tenant('other.test', 'Other'), 'Foreign');

    expect(ProviderConnection::query()->find($foreign->id))->toBeNull()
        ->and(fn () => app(ProviderAdapters::class)->forConnection($foreign->id))->toThrow(ModelNotFoundException::class);
});

it('respects the licence limit for provider connections', function (): void {
    app()->instance(Entitlements::class, new UnlicensedEntitlements);

    expect(fn () => ProviderFixtures::connection($this->tenant))->toThrow(EntitlementLimitReached::class);
});

it('audits changes without ever recording credentials', function (): void {
    $connection = ProviderFixtures::connection($this->tenant, 'Mumbai', secret: 'TOP-SECRET-VALUE');
    app(ProviderConnections::class)->rotateCredentials($connection, ['api_key' => 'k2', 'secret_key' => 'NEW-SECRET-VALUE']);
    app(ProviderConnections::class)->setEnabled($connection, false);

    $logs = AuditLog::query()->where('subject_id', $connection->id)->orderBy('id')->pluck('action')->all();
    expect($logs)->toBe(['connection.created', 'connection.credentials_rotated', 'connection.disabled'])
        ->and(json_encode(AuditLog::query()->get()->toArray()))->not->toContain('TOP-SECRET-VALUE')->not->toContain('NEW-SECRET-VALUE');
});

it('stops sending work to a disabled connection and resumes after re-enabling', function (): void {
    $connection = ProviderFixtures::connection($this->tenant);

    app(ProviderConnections::class)->setEnabled($connection, false);
    expect($connection->refresh()->status)->toBe(ConnectionStatus::Disabled)
        ->and($connection->status->acceptsWork())->toBeFalse();

    app(ProviderConnections::class)->setEnabled($connection, true);
    expect($connection->refresh()->status)->toBe(ConnectionStatus::Active);
});
