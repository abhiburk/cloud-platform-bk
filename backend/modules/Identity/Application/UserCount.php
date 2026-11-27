<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\Models\StaffUser;

/** The licence "users" limit counts active staff and portal users of the tenant. */
final class UserCount
{
    public static function active(): int
    {
        return StaffUser::query()->where('status', StaffUser::STATUS_ACTIVE)->count()
            + PortalUser::query()->where('status', PortalUser::STATUS_ACTIVE)->count();
    }
}
