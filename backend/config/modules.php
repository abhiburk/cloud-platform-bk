<?php

declare(strict_types=1);

use Modules\Billing\BillingServiceProvider;
use Modules\Catalog\CatalogServiceProvider;
use Modules\Compute\ComputeServiceProvider;
use Modules\Customers\CustomersServiceProvider;
use Modules\Helpdesk\HelpdeskServiceProvider;
use Modules\Identity\IdentityServiceProvider;
use Modules\Inventory\InventoryServiceProvider;
use Modules\Licensing\LicensingServiceProvider;
use Modules\Lifecycle\LifecycleServiceProvider;
use Modules\Networking\NetworkingServiceProvider;
use Modules\Notifications\NotificationsServiceProvider;
use Modules\Onboarding\OnboardingServiceProvider;
use Modules\Operations\OperationsServiceProvider;
use Modules\Orchestration\OrchestrationServiceProvider;
use Modules\Platform\PlatformServiceProvider;
use Modules\ProviderConnections\ProviderConnectionsServiceProvider;
use Modules\Shared\SharedServiceProvider;
use Modules\Storage\StorageServiceProvider;
use Modules\Usage\UsageServiceProvider;
use Modules\Webhooks\WebhooksServiceProvider;

/*
| Business modules (ADR-0001, ADR-0020). Order follows the dependency layers in docs/MODULE_BOUNDARIES.md.
*/

return [

    'providers' => [
        SharedServiceProvider::class,       // layer 0
        PlatformServiceProvider::class,     // layer 1
        LicensingServiceProvider::class,    // layer 1
        CustomersServiceProvider::class,    // layer 2
        IdentityServiceProvider::class,     // layer 3
        ProviderConnectionsServiceProvider::class, // layer 3
        InventoryServiceProvider::class,    // layer 4
        NotificationsServiceProvider::class, // layer 4
        CatalogServiceProvider::class,      // layer 5
        OperationsServiceProvider::class,   // layer 5
        UsageServiceProvider::class,        // layer 5
        HelpdeskServiceProvider::class,     // layer 5
        BillingServiceProvider::class,      // layer 6 (reads usage)
        ComputeServiceProvider::class,      // layer 6
        StorageServiceProvider::class,      // layer 6
        NetworkingServiceProvider::class,   // layer 6
        WebhooksServiceProvider::class,     // layer 6
        OrchestrationServiceProvider::class, // layer 7
        LifecycleServiceProvider::class,    // layer 7
        OnboardingServiceProvider::class,   // layer 7
    ],

];
