<?php

declare(strict_types=1);

namespace Modules\Billing;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Billing\Application\BillingHooks;
use Modules\Billing\Application\BillingSettingsService;
use Modules\Billing\Console\RetryBillingCommand;
use Modules\Billing\Contracts\BillingProvider;
use Modules\Billing\Contracts\BillingSettingsStore;
use Modules\Billing\Contracts\BillingWorkflow;
use Modules\Billing\Domain\Models\BillingRegistration;
use Modules\Billing\Infrastructure\BillingOutboxHandler;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/**
 * Billing contract and provisioning hooks (Phase 10, ADR-0010/0011/0024). No CloudBill calls until its adapter
 * (Phase 14) is configured as `cloud-platform.billing.provider`.
 */
final class BillingServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BillingProvider::class, static function (Application $app): BillingProvider {
            $provider = $app->make(config()->string('cloud-platform.billing.provider'));

            return $provider instanceof BillingProvider ? $provider : throw new \LogicException('cloud-platform.billing.provider must implement BillingProvider.');
        });
        $this->app->bind(BillingWorkflow::class, BillingHooks::class);
        $this->app->bind(BillingSettingsStore::class, BillingSettingsService::class);

        config(['cloud-platform.outbox.handlers' => [
            ...config()->array('cloud-platform.outbox.handlers', []),
            'billing.register_resource' => BillingOutboxHandler::class,
            'billing.release_preauthorization' => BillingOutboxHandler::class,
        ]]);
    }

    public function boot(): void
    {
        parent::boot();

        Relation::morphMap(['billing_registration' => BillingRegistration::class]);

        if ($this->app->runningInConsole()) {
            $this->commands([RetryBillingCommand::class]);
        }
    }
}
