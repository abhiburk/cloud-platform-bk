<?php

declare(strict_types=1);

namespace Modules\Onboarding;

use Illuminate\Support\Facades\Event;
use Modules\Billing\Domain\Events\BillingReadinessChanged;
use Modules\Identity\Contracts\PendingCustomerAccess;
use Modules\Onboarding\Application\Journey;
use Modules\Onboarding\Infrastructure\OnboardingPendingAccess;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Self-service sign-up and onboarding (Phase 14A v2, ADR-0039). Layer 7: it combines Identity, Customers and Billing. */
final class OnboardingServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PendingCustomerAccess::class, OnboardingPendingAccess::class);
    }

    public function boot(): void
    {
        parent::boot();

        Event::listen(BillingReadinessChanged::class, static fn (BillingReadinessChanged $event) => app(Journey::class)->billingChanged($event->customerId));
    }
}
