<?php

declare(strict_types=1);

namespace Modules\Billing;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Billing\Application\BillingHooks;
use Modules\Billing\Application\BillingSettingsService;
use Modules\Billing\Application\EnforcementGateway;
use Modules\Billing\Application\OnboardingBilling;
use Modules\Billing\Console\ReconcileBillingCommand;
use Modules\Billing\Console\RetryBillingCommand;
use Modules\Billing\Console\SyncBillingCommand;
use Modules\Billing\Contracts\BillingDirectory;
use Modules\Billing\Contracts\BillingEnforcement;
use Modules\Billing\Contracts\BillingOnboarding;
use Modules\Billing\Contracts\BillingProvider;
use Modules\Billing\Contracts\BillingSettingsStore;
use Modules\Billing\Contracts\BillingWorkflow;
use Modules\Billing\Domain\Models\BillingCustomerLink;
use Modules\Billing\Domain\Models\BillingRegistration;
use Modules\Billing\Domain\Models\BillingSettings;
use Modules\Billing\Infrastructure\BillingOutboxHandler;
use Modules\Billing\Infrastructure\CloudBill\CloudBillBillingProvider;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/**
 * Billing contract, provisioning hooks (Phase 10) and the CloudBill integration (Phase 14, ADR-0032). Layer 6: it reads
 * usage. No CloudBill call happens until a tenant connects CloudBill.
 */
final class BillingServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BillingProvider::class, static function (Application $app): BillingProvider {
            $provider = $app->make(config()->string('cloud-platform.billing.provider'));

            return $provider instanceof BillingProvider ? $provider : throw new \LogicException('cloud-platform.billing.provider must implement BillingProvider.');
        });
        // Lookups come from the same engine when it offers them (the CloudBill adapter does).
        $this->app->bind(BillingDirectory::class, static function (Application $app): BillingDirectory {
            $provider = $app->make(BillingProvider::class);

            return $provider instanceof BillingDirectory ? $provider : new CloudBillBillingProvider;
        });
        $this->app->bind(BillingWorkflow::class, BillingHooks::class);
        $this->app->bind(BillingEnforcement::class, EnforcementGateway::class);
        $this->app->bind(BillingSettingsStore::class, BillingSettingsService::class);
        $this->app->bind(BillingOnboarding::class, OnboardingBilling::class);

        config(['cloud-platform.outbox.handlers' => [
            ...config()->array('cloud-platform.outbox.handlers', []),
            'billing.register_resource' => BillingOutboxHandler::class,
            'billing.release_preauthorization' => BillingOutboxHandler::class,
        ]]);
    }

    public function boot(): void
    {
        parent::boot();

        Relation::morphMap([
            'billing_registration' => BillingRegistration::class,
            'billing_settings' => BillingSettings::class,
            'billing_customer_link' => BillingCustomerLink::class,
        ]);

        if ($this->app->runningInConsole()) {
            $this->commands([RetryBillingCommand::class, SyncBillingCommand::class, ReconcileBillingCommand::class]);
        }
    }
}
