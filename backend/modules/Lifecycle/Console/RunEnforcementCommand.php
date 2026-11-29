<?php

declare(strict_types=1);

namespace Modules\Lifecycle\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Contracts\BillingEnforcement;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;
use Modules\Lifecycle\Application\EnforcementExecutor;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;

/** Every minute: open billing directives (polling, so nothing depends on webhooks), progress and acknowledgements. */
final class RunEnforcementCommand extends Command
{
    protected $signature = 'cloud-platform:enforcement:run';

    protected $description = 'Carry out and acknowledge billing enforcement directives';

    public function handle(TenantContext $context): int
    {
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            $context->run(Scalar::string($tenantId), function (): void {
                if (! app(BillingEnforcement::class)->configured()) {
                    return;
                }
                try {
                    app(EnforcementExecutor::class)->run();
                } catch (BillingUnavailable $exception) {
                    $this->warn("Billing unavailable: {$exception->getMessage()}");
                }
            });
        }

        return self::SUCCESS;
    }
}
