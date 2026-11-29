<?php

declare(strict_types=1);

namespace Modules\Lifecycle\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Lifecycle\Application\DriftDetector;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;

/** Drift detection for every connection (also runs after each inventory synchronisation). */
final class DetectDriftCommand extends Command
{
    protected $signature = 'cloud-platform:lifecycle:detect-drift';

    protected $description = 'Compare decided resource states with what the providers report';

    public function handle(TenantContext $context, DriftDetector $detector): int
    {
        foreach (DB::table('provider_connections')->get(['id', 'tenant_id']) as $connection) {
            $counts = $context->run(Scalar::string($connection->tenant_id), static fn (): array => $detector->detect(Scalar::string($connection->id)));
            $this->line(Scalar::string($connection->id).': '.json_encode($counts));
        }

        return self::SUCCESS;
    }
}
