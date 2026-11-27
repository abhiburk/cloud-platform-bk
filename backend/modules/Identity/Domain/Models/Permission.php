<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Spatie\Permission\Models\Permission as SpatiePermission;

/** spatie/laravel-permission permission with a UUID key. */
final class Permission extends SpatiePermission
{
    use HasUuids;
}
