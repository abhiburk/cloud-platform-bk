<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Health;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Contracts\HealthCheck;

final class DatabaseCheck implements HealthCheck
{
    public function name(): string
    {
        return 'database';
    }

    public function check(): bool
    {
        return DB::selectOne('SELECT 1 AS ok') !== null;
    }
}
