<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Infrastructure;

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Encrypts provider credentials with a key of their own (CLOUD_PLATFORM_CREDENTIALS_KEY, docs/SECURITY.md §5), so
 * rotating APP_KEY never touches them and a leaked APP_KEY alone does not reveal them. Previous keys
 * (CLOUD_PLATFORM_CREDENTIALS_PREVIOUS_KEYS, comma-separated) still decrypt during a rotation.
 */
final class CredentialEncrypter
{
    private ?Encrypter $encrypter = null;

    /** @param  array<string, string>  $credentials */
    public function encrypt(#[\SensitiveParameter] array $credentials): string
    {
        return $this->encrypter()->encryptString(json_encode($credentials, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, string> */
    public function decrypt(string $payload): array
    {
        $decoded = json_decode($this->encrypter()->decryptString($payload), true, flags: JSON_THROW_ON_ERROR);

        $credentials = [];
        foreach (is_array($decoded) ? $decoded : [] as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $credentials[$key] = $value;
            }
        }

        return $credentials;
    }

    public static function generateKey(): string
    {
        return 'base64:'.base64_encode(Encrypter::generateKey('aes-256-gcm'));
    }

    private function encrypter(): Encrypter
    {
        if ($this->encrypter !== null) {
            return $this->encrypter;
        }

        $key = self::parse(config()->string('cloud-platform.credentials.key', ''));
        if ($key === '') {
            throw new RuntimeException('CLOUD_PLATFORM_CREDENTIALS_KEY is not set. Generate one with: php artisan cloud-platform:credentials:key');
        }

        $previous = array_values(array_filter(array_map(
            self::parse(...),
            explode(',', config()->string('cloud-platform.credentials.previous_keys', '')),
        )));

        return $this->encrypter = (new Encrypter($key, 'aes-256-gcm'))->previousKeys($previous);
    }

    private static function parse(string $key): string
    {
        $key = trim($key);

        return Str::startsWith($key, 'base64:') ? (string) base64_decode(Str::after($key, 'base64:'), true) : $key;
    }
}
