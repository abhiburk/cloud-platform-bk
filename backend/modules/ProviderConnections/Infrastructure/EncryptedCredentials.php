<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Infrastructure;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/** @implements CastsAttributes<array<string, string>, array<string, string>> */
final class EncryptedCredentials implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        return is_string($value) ? app(CredentialEncrypter::class)->decrypt($value) : [];
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        $credentials = [];
        foreach (is_array($value) ? $value : [] as $name => $secret) {
            if (is_string($name) && is_scalar($secret)) {
                $credentials[$name] = (string) $secret;
            }
        }

        return app(CredentialEncrypter::class)->encrypt($credentials);
    }
}
