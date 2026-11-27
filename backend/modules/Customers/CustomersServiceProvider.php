<?php

declare(strict_types=1);

namespace Modules\Customers;

use Illuminate\Support\Facades\Gate;
use Modules\Customers\Application\Policies\CustomerPolicy;
use Modules\Customers\Domain\Models\Customer;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Operational customers (minimal until Phase 6). */
final class CustomersServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        Gate::policy(Customer::class, CustomerPolicy::class);
    }
}
