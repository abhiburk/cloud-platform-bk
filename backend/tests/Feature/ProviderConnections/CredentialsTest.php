<?php

declare(strict_types=1);

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Modules\ProviderConnections\Contracts\ProviderAdapters;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Modules\ProviderConnections\Infrastructure\CredentialEncrypter;
use Tests\Support\ProviderFixtures;

/*
| Secure credential storage (docs/SECURITY.md §5): own key, never in clear text, never serialised.
*/

beforeEach(fn () => ProviderFixtures::install());

function freshEncrypter(): CredentialEncrypter
{
    app()->forgetInstance(CredentialEncrypter::class);

    return app(CredentialEncrypter::class);
}

it('stores credentials encrypted, never in clear text', function (): void {
    $connection = ProviderFixtures::connection($this->tenant, secret: 'plain-text-secret');

    $raw = DB::table('provider_connections')->where('id', $connection->id)->value('credentials');

    expect($raw)->not->toContain('plain-text-secret')->not->toContain('secret_key')
        ->and($connection->refresh()->credentials['secret_key'])->toBe('plain-text-secret');
});

it('uses its own key: changing APP_KEY does not affect credentials, a different credentials key cannot read them', function (): void {
    $connection = ProviderFixtures::connection($this->tenant, secret: 'kept');

    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    expect(ProviderConnection::query()->findOrFail($connection->id)->credentials['secret_key'])->toBe('kept');

    config(['cloud-platform.credentials.key' => CredentialEncrypter::generateKey()]);
    freshEncrypter();
    expect(fn () => ProviderConnection::query()->findOrFail($connection->id)->credentials)->toThrow(DecryptException::class);
});

it('rotates the credentials key: previous key still decrypts, re-encrypt moves everything to the new key', function (): void {
    $old = config('cloud-platform.credentials.key');
    $connection = ProviderFixtures::connection($this->tenant, secret: 'rotate-me');

    config(['cloud-platform.credentials.key' => CredentialEncrypter::generateKey(), 'cloud-platform.credentials.previous_keys' => $old]);
    freshEncrypter();
    expect(ProviderConnection::query()->findOrFail($connection->id)->credentials['secret_key'])->toBe('rotate-me');

    $this->artisan('cloud-platform:credentials:reencrypt')->assertSuccessful();

    config(['cloud-platform.credentials.previous_keys' => '']);
    freshEncrypter();
    expect(ProviderConnection::query()->findOrFail($connection->id)->credentials['secret_key'])->toBe('rotate-me');
});

it('refuses to work without a credentials key', function (): void {
    config(['cloud-platform.credentials.key' => '']);
    freshEncrypter();

    expect(fn () => ProviderFixtures::connection($this->tenant))->toThrow(RuntimeException::class, 'CLOUD_PLATFORM_CREDENTIALS_KEY');
});

it('never serialises credentials (arrays, JSON, debug output)', function (): void {
    $connection = ProviderFixtures::connection($this->tenant, secret: 'do-not-leak');
    $settings = app(ProviderAdapters::class)->forConnection($connection->id)->settings;

    expect($connection->toArray())->not->toHaveKey('credentials')
        ->and($connection->toJson())->not->toContain('do-not-leak')
        ->and(print_r($settings, true))->not->toContain('do-not-leak');
});

it('generates valid keys', function (): void {
    $this->artisan('cloud-platform:credentials:key')->expectsOutputToContain('base64:')->assertSuccessful();
    expect(strlen((string) base64_decode(substr(CredentialEncrypter::generateKey(), 7), true)))->toBe(32);
});
