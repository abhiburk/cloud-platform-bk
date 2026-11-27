<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Shared\Contracts\TenantContext;
use Tests\Support\Fixtures;
use Tests\TestCase;

/*
| Feature tests run against one tenant on the default test host (APP_URL in .env.testing), with the permission
| catalogue synced and the tenant context set for code called directly from tests. Requests resolve the tenant
| from their own hostname, as in production.
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function (): void {
        Fixtures::permissions();
        $this->tenant = Fixtures::tenant();
        app(TenantContext::class)->set($this->tenant->id);
    })
    ->in('Feature');
