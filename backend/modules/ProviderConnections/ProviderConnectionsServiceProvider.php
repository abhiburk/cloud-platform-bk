<?php

declare(strict_types=1);

namespace Modules\ProviderConnections;

use Illuminate\Support\Facades\Gate;
use Modules\ProviderConnections\Application\Policies\ProviderConnectionPolicy;
use Modules\ProviderConnections\Console\CheckConnectionsCommand;
use Modules\ProviderConnections\Console\GenerateCredentialsKeyCommand;
use Modules\ProviderConnections\Console\ReencryptCredentialsCommand;
use Modules\ProviderConnections\Contracts\ConnectionDirectory;
use Modules\ProviderConnections\Contracts\ProviderAdapters;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Modules\ProviderConnections\Infrastructure\ConfigProviderRegistry;
use Modules\ProviderConnections\Infrastructure\CredentialEncrypter;
use Modules\ProviderConnections\Infrastructure\EloquentConnectionDirectory;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Provider connections, adapter registry and contracts, credentials, capabilities and health (ADR-0006). */
final class ProviderConnectionsServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CredentialEncrypter::class);
        $this->app->singleton(ConfigProviderRegistry::class);
        $this->app->alias(ConfigProviderRegistry::class, ProviderAdapters::class);
        $this->app->bind(ConnectionDirectory::class, EloquentConnectionDirectory::class);
    }

    public function boot(): void
    {
        parent::boot();

        Gate::policy(ProviderConnection::class, ProviderConnectionPolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([CheckConnectionsCommand::class, GenerateCredentialsKeyCommand::class, ReencryptCredentialsCommand::class]);
        }
    }
}
