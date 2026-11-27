<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Spatie\Permission\Models\Role as SpatieRole;

/** spatie/laravel-permission role with a UUID key. */
final class Role extends SpatieRole
{
    use HasUuids;
}
