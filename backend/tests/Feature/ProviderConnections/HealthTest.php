<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Queue;
use Modules\ProviderConnections\Application\ConnectionHealthChecker;
use Modules\ProviderConnections\Application\ProviderConnections;
use Modules\ProviderConnections\Domain\ConnectionStatus;
use Modules\ProviderConnections\Domain\Models\ConnectionHealthCheck;
use Modules\ProviderConnections\Infrastructure\Jobs\CheckConnectionHealth;
use Tests\Support\FakeProvider\FakeProviderAdapter;
use Tests\Support\Fixtures;
use Tests\Support\ProviderFixtures;

/*
| Connection health and status, tracked per connection (docs/PROVIDER_ADAPTERS.md §5).
*/

beforeEach(fn () => ProviderFixtures::install());

it('tracks each connection independently: one failing never affects another', function (): void {
    $mumbai = ProviderFixtures::connection($this->tenant, 'Mumbai', 'https://mumbai.fake.test');
    $pune = ProviderFixtures::connection($this->tenant, 'Pune', 'https://pune.fake.test');
    FakeProviderAdapter::$health['https://pune.fake.test'] = 'down';

    $checker = app(ConnectionHealthChecker::class);
    $checker->check($mumbai->refresh());
    $checker->check($pune->refresh());

    expect($mumbai->refresh()->status)->toBe(ConnectionStatus::Active)
        ->and($pune->refresh()->status)->toBe(ConnectionStatus::Degraded)
        ->and($pune->status_message)->toBe('Connection timed out.');
});

it('opens the circuit after repeated failures and closes it on the next success', function (): void {
    $connection = ProviderFixtures::connection($this->tenant, endpoint: 'https://flaky.test');
    FakeProviderAdapter::$health['https://flaky.test'] = 'down';
    $checker = app(ConnectionHealthChecker::class);

    $checker->check($connection->refresh());
    $checker->check($connection->refresh());
    expect($connection->refresh()->status)->toBe(ConnectionStatus::Degraded)->and($connection->status->acceptsWork())->toBeTrue();

    $checker->check($connection->refresh());
    expect($connection->refresh()->status)->toBe(ConnectionStatus::Unreachable)
        ->and($connection->consecutive_failures)->toBe(3)
        ->and($connection->status->acceptsWork())->toBeFalse();

    FakeProviderAdapter::$health['https://flaky.test'] = 'ok';
    $checker->check($connection->refresh());
    expect($connection->refresh()->status)->toBe(ConnectionStatus::Active)->and($connection->consecutive_failures)->toBe(0);
});

it('marks rejected credentials as auth_failed at once', function (): void {
    $connection = ProviderFixtures::connection($this->tenant, endpoint: 'https://badkey.test');
    FakeProviderAdapter::$health['https://badkey.test'] = 'auth';

    app(ConnectionHealthChecker::class)->check($connection->refresh());

    expect($connection->refresh()->status)->toBe(ConnectionStatus::AuthFailed)
        ->and($connection->status->acceptsWork())->toBeFalse();
});

it('never shows unexpected errors (which may contain secrets) to staff', function (): void {
    $connection = ProviderFixtures::connection($this->tenant, endpoint: 'https://boom.test', secret: 'leaky-secret');
    FakeProviderAdapter::$health['https://boom.test'] = 'boom';

    $check = app(ConnectionHealthChecker::class)->check($connection->refresh());

    expect($check->outcome)->toBe('error')
        ->and($check->message)->not->toContain('leaky-secret')
        ->and($connection->refresh()->status_message)->not->toContain('leaky-secret');
});

it('keeps a health history per connection', function (): void {
    $connection = ProviderFixtures::connection($this->tenant);
    app(ConnectionHealthChecker::class)->check($connection->refresh());

    expect(ConnectionHealthCheck::query()->where('connection_id', $connection->id)->count())->toBe(2)
        ->and(ConnectionHealthCheck::query()->where('connection_id', $connection->id)->first()?->outcome)->toBe('ok');
});

it('schedules one check per enabled connection, across tenants, carrying only ids', function (): void {
    $mine = ProviderFixtures::connection($this->tenant, 'Mine');
    $theirs = ProviderFixtures::connection(Fixtures::tenant('other.test', 'Other'), 'Theirs');
    $disabled = ProviderFixtures::connection($this->tenant, 'Off');
    app(ProviderConnections::class)->setEnabled($disabled, false);

    Queue::fake();
    $this->artisan('cloud-platform:connections:check')->assertSuccessful();

    Queue::assertPushed(CheckConnectionHealth::class, 2);
    Queue::assertPushed(CheckConnectionHealth::class, fn (CheckConnectionHealth $job): bool => in_array($job->connectionId, [$mine->id, $theirs->id], true));
    Queue::assertNotPushed(CheckConnectionHealth::class, fn (CheckConnectionHealth $job): bool => $job->connectionId === $disabled->id);
});
