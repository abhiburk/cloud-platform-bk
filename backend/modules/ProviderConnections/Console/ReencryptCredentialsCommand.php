<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\ProviderConnections\Infrastructure\CredentialEncrypter;
use Modules\Shared\Domain\Scalar;

/**
 * Key rotation (docs/SECURITY.md §5): set the new key as CLOUD_PLATFORM_CREDENTIALS_KEY, the old one in
 * CLOUD_PLATFORM_CREDENTIALS_PREVIOUS_KEYS, run this, then remove the old key.
 */
final class ReencryptCredentialsCommand extends Command
{
    protected $signature = 'cloud-platform:credentials:reencrypt';

    protected $description = 'Re-encrypt all provider credentials with the current credentials key';

    public function handle(CredentialEncrypter $encrypter): int
    {
        $count = 0;

        DB::transaction(function () use ($encrypter, &$count): void {
            foreach (DB::table('provider_connections')->lockForUpdate()->get(['id', 'credentials']) as $row) {
                DB::table('provider_connections')->where('id', $row->id)->update([
                    'credentials' => $encrypter->encrypt($encrypter->decrypt(Scalar::string($row->credentials))),
                ]);
                $count++;
            }
        });

        $this->info("Re-encrypted credentials of {$count} connection(s).");

        return self::SUCCESS;
    }
}
