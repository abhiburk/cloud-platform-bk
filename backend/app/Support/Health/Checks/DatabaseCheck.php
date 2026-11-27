<?php

declare(strict_types=1);

namespace App\Support\Health\Checks;

use App\Support\Health\HealthCheck;
use Illuminate\Support\Facades\DB;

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
