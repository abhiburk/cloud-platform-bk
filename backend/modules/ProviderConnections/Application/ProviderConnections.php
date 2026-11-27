<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Application;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Licensing\Contracts\Entitlements;
use Modules\ProviderConnections\Contracts\Data\FieldDefinition;
use Modules\ProviderConnections\Contracts\Data\ProviderDefinition;
use Modules\ProviderConnections\Domain\ConnectionStatus;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Modules\ProviderConnections\Infrastructure\ConfigProviderRegistry;
use Modules\ProviderConnections\Infrastructure\Jobs\CheckConnectionHealth;
use Modules\Shared\Infrastructure\Audit\Audit;

/**
 * Creates and changes provider connections of the current tenant. Credentials and configuration are validated
 * against the provider type's definition; credential values never reach the audit log. Every change schedules a
 * health check, which detects capabilities.
 */
final readonly class ProviderConnections
{
    public function __construct(
        private ConfigProviderRegistry $registry,
        private Entitlements $entitlements,
        private Audit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $credentials
     * @param  array<string, mixed>  $config
     */
    public function create(string $type, string $name, string $endpointUrl, #[\SensitiveParameter] array $credentials, array $config = []): ProviderConnection
    {
        $definition = $this->registry->definition($type)
            ?? throw ValidationException::withMessages(['provider_type' => 'This provider type is not installed.']);

        $this->validateBasics($name, $endpointUrl);
        $credentials = $this->validateFields($definition->credentialFields, $credentials, 'credentials');
        $config = $this->validateFields($definition->configFields, $config, 'config');

        $connection = DB::transaction(function () use ($type, $name, $endpointUrl, $credentials, $config): ProviderConnection {
            $this->entitlements->ensureWithinLimit('provider_connections', ProviderConnection::query()->count());
            $this->assertNameFree($name);

            $connection = ProviderConnection::query()->create([
                'provider_type' => $type,
                'name' => trim($name),
                'endpoint_url' => $endpointUrl,
                'credentials' => $credentials,
                'credentials_changed_at' => Date::now(),
                'config' => $config,
                'status' => ConnectionStatus::Pending,
            ]);
            $this->audit->record('connection.created', $connection, ['provider_type' => $type, 'name' => $connection->name, 'endpoint_url' => $endpointUrl]);

            return $connection;
        });

        CheckConnectionHealth::dispatch($connection->id)->afterCommit();

        return $connection;
    }

    /** @param  array<string, mixed>  $config */
    public function update(ProviderConnection $connection, string $name, string $endpointUrl, array $config): void
    {
        $definition = $this->definitionOf($connection);
        $this->validateBasics($name, $endpointUrl);
        $config = $this->validateFields($definition->configFields, $config, 'config');

        DB::transaction(function () use ($connection, $name, $endpointUrl, $config): void {
            $this->assertNameFree($name, $connection->id);
            $connection->forceFill(['name' => trim($name), 'endpoint_url' => $endpointUrl, 'config' => $config])->save();
            $this->audit->record('connection.updated', $connection, ['name' => $connection->name, 'endpoint_url' => $endpointUrl, 'config' => $config]);
        });

        $this->recheck($connection);
    }

    /** @param  array<string, mixed>  $credentials */
    public function rotateCredentials(ProviderConnection $connection, #[\SensitiveParameter] array $credentials): void
    {
        $credentials = $this->validateFields($this->definitionOf($connection)->credentialFields, $credentials, 'credentials');

        DB::transaction(function () use ($connection, $credentials): void {
            $connection->forceFill(['credentials' => $credentials, 'credentials_changed_at' => Date::now()])->save();
            $this->audit->record('connection.credentials_rotated', $connection);
        });

        $this->recheck($connection);
    }

    public function setEnabled(ProviderConnection $connection, bool $enabled): void
    {
        DB::transaction(function () use ($connection, $enabled): void {
            if ($enabled && $connection->status === ConnectionStatus::Disabled) {
                $this->entitlements->ensureWithinLimit('provider_connections', ProviderConnection::query()->where('status', '!=', ConnectionStatus::Disabled->value)->count());
            }
            $connection->forceFill([
                'status' => $enabled ? ConnectionStatus::Pending : ConnectionStatus::Disabled,
                'status_message' => $enabled ? null : 'Disabled by staff.',
                'consecutive_failures' => 0,
            ])->save();
            $this->audit->record($enabled ? 'connection.enabled' : 'connection.disabled', $connection);
        });

        if ($enabled) {
            CheckConnectionHealth::dispatch($connection->id)->afterCommit();
        }
    }

    private function recheck(ProviderConnection $connection): void
    {
        if ($connection->status !== ConnectionStatus::Disabled) {
            CheckConnectionHealth::dispatch($connection->id)->afterCommit();
        }
    }

    private function definitionOf(ProviderConnection $connection): ProviderDefinition
    {
        return $this->registry->definition($connection->provider_type)
            ?? throw ValidationException::withMessages(['provider_type' => 'This provider type is not installed.']);
    }

    private function validateBasics(string $name, string $endpointUrl): void
    {
        Validator::make(['name' => $name, 'endpoint_url' => $endpointUrl], [
            'name' => ['required', 'string', 'max:100'],
            'endpoint_url' => ['required', 'string', 'max:2048', 'url:http,https'],
        ])->validate();
    }

    /**
     * Only the fields the provider type defines are kept; each validated by its rules.
     *
     * @param  list<FieldDefinition>  $fields
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    private function validateFields(array $fields, #[\SensitiveParameter] array $values, string $prefix): array
    {
        $rules = [];
        foreach ($fields as $field) {
            $rules[$field->name] = $field->rules;
        }

        try {
            /** @var array<string, mixed> $valid */
            $valid = Validator::make($values, $rules)->validate();
        } catch (ValidationException $exception) {
            $messages = [];
            foreach ($exception->errors() as $field => $errors) {
                $messages["{$prefix}.{$field}"] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }

        $clean = [];
        foreach ($fields as $field) {
            $value = $valid[$field->name] ?? null;
            if (is_scalar($value)) {
                $clean[$field->name] = (string) $value;
            }
        }

        return $clean;
    }

    private function assertNameFree(string $name, ?string $exceptId = null): void
    {
        $taken = ProviderConnection::query()
            ->whereRaw('lower(name) = lower(?)', [trim($name)])
            ->when($exceptId !== null, static fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => 'Another connection already has this name.']);
        }
    }
}
