<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Modules\Identity\Contracts\StaffDirectory;
use Modules\Identity\Contracts\StaffMember;
use Modules\Identity\Domain\Models\StaffUser;

final readonly class EloquentStaffDirectory implements StaffDirectory
{
    public function find(string $staffUserId): ?StaffMember
    {
        $user = StaffUser::query()->whereKey($staffUserId)->where('status', 'active')->first();

        return $user === null ? null : new StaffMember($user->id, $user->name, $user->email);
    }
}
