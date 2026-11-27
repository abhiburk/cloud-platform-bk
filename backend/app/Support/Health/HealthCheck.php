<?php

declare(strict_types=1);

namespace App\Support\Health;

/** One readiness check (deployment-architecture.md §6). Throwing counts as failing. */
interface HealthCheck
{
    public function name(): string;

    public function check(): bool;
}
