<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

interface StaffDirectory
{
    /** An active staff user of the current tenant, or null. */
    public function find(string $staffUserId): ?StaffMember;
}
