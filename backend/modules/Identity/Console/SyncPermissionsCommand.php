<?php

declare(strict_types=1);

namespace Modules\Identity\Console;

use Illuminate\Console\Command;
use Modules\Identity\Application\PermissionSync;

final class SyncPermissionsCommand extends Command
{
    protected $signature = 'cloud-platform:permissions:sync';

    protected $description = 'Write the permission catalogue and system roles to the database (idempotent; run on deploy)';

    public function handle(PermissionSync $sync): int
    {
        $sync->sync();
        $this->info('Permissions and roles are up to date.');

        return self::SUCCESS;
    }
}
