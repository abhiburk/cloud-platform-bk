<?php

declare(strict_types=1);

namespace App\Support\Health\Checks;

use App\Support\Health\HealthCheck;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;

/** Queue workers run under Horizon; at least one running, unpaused master supervisor means jobs are processed. */
final readonly class QueueCheck implements HealthCheck
{
    public function __construct(private MasterSupervisorRepository $masters) {}

    public function name(): string
    {
        return 'queue';
    }

    public function check(): bool
    {
        foreach ($this->masters->all() as $master) {
            if (is_object($master) && ($master->status ?? null) === 'running') {
                return true;
            }
        }

        return false;
    }
}
