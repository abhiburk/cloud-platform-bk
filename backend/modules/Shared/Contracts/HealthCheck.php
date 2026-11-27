<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

/** One readiness check (docs/PRODUCTION_DEPLOYMENT.md §6). Throwing counts as failing. */
interface HealthCheck
{
    public function name(): string;

    public function check(): bool;
}
