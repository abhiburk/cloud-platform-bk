<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Console;

use Illuminate\Console\Command;
use Modules\ProviderConnections\Infrastructure\CredentialEncrypter;

/** Prints a new CLOUD_PLATFORM_CREDENTIALS_KEY. Store it in the secret store; back it up separately from the database. */
final class GenerateCredentialsKeyCommand extends Command
{
    protected $signature = 'cloud-platform:credentials:key';

    protected $description = 'Generate a key for encrypting provider credentials';

    public function handle(): int
    {
        $this->line(CredentialEncrypter::generateKey());

        return self::SUCCESS;
    }
}
