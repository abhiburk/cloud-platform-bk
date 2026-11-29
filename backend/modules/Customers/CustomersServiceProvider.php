<?php

declare(strict_types=1);

namespace Modules\Customers;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Modules\Customers\Application\PendingCustomers;
use Modules\Customers\Application\Policies\CustomerPolicy;
use Modules\Customers\Application\Policies\ResellerPolicy;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Customers\Contracts\CustomerOnboarding;
use Modules\Customers\Domain\Models\Customer;
use Modules\Customers\Domain\Models\Reseller;
use Modules\Customers\Infrastructure\EloquentCustomerDirectory;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Operational customers, contacts and resellers (Phase 6). */
final class CustomersServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CustomerDirectory::class, EloquentCustomerDirectory::class);
        $this->app->bind(CustomerOnboarding::class, PendingCustomers::class);
    }

    public function boot(): void
    {
        parent::boot();

        // Stable aliases in the audit log, so other modules can audit against a customer by alias + id.
        Relation::morphMap(['customer' => Customer::class, 'reseller' => Reseller::class]);

        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(Reseller::class, ResellerPolicy::class);
    }
}
