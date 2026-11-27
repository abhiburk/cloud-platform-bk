<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

/** Sanctum API token with a UUID key (database-design conventions). The owner lookup stays tenant-scoped. */
final class PersonalAccessToken extends SanctumToken
{
    use HasUuids;
}
