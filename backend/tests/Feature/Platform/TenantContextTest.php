<?php

declare(strict_types=1);

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Modules\Customers\Domain\Models\Customer;
use Modules\Identity\Application\StaffUsers;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Platform\Domain\Models\Tenant;
use Modules\Platform\Domain\Models\TenantDomain;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Exceptions\TenantContextMissing;
use Tests\Support\Fixtures;

/*
| Tenant context (docs/MULTI_TENANCY.md §3–4): from the verified hostname or trusted code only; queries fail closed.
*/

it('resolves the tenant from a verified hostname', function (): void {
    Fixtures::tenant('portal.other.test', 'Other Cloud');

    $this->getJson('/api/v1/portal/config')->assertOk()->assertJsonPath('data.name', 'Acme Cloud');
    $this->getJson('http://portal.other.test/api/v1/portal/config')->assertOk()->assertJsonPath('data.name', 'Other Cloud');
    $this->getJson('http://PORTAL.Other.test/api/v1/portal/config')->assertOk()->assertJsonPath('data.name', 'Other Cloud');
});

it('answers 404 for unknown, unverified and suspended-tenant hostnames', function (): void {
    $unverified = Fixtures::tenant('unverified.test', 'Pending');
    TenantDomain::query()->where('tenant_id', $unverified->id)->update(['verified_at' => null]);
    $suspended = Fixtures::tenant('suspended.test', 'Suspended');
    $suspended->forceFill(['status' => Tenant::STATUS_SUSPENDED])->save();

    foreach (['unknown.test', 'unverified.test', 'suspended.test'] as $host) {
        $this->getJson("http://{$host}/api/v1")->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->get("http://{$host}/admin/login")->assertNotFound();
    }
});

it('ignores any tenant id a client sends', function (): void {
    $other = Fixtures::tenant('other.test', 'Other Cloud');

    $this->getJson('/api/v1/portal/config?tenant_id='.$other->id, ['X-Tenant-Id' => $other->id])
        ->assertOk()->assertJsonPath('data.name', 'Acme Cloud');
});

it('refuses tenant-owned queries without a tenant context instead of returning everything', function (): void {
    app(TenantContext::class)->forget();

    expect(fn () => Customer::query()->count())->toThrow(TenantContextMissing::class);
});

it('scopes reads and writes to the current tenant', function (): void {
    $other = Fixtures::tenant('other.test', 'Other');
    Fixtures::customer($this->tenant, 'Mine');
    $foreign = Fixtures::customer($other, 'Theirs');

    expect(Customer::query()->pluck('name')->all())->toBe(['Mine'])
        ->and(Customer::query()->find($foreign->id))->toBeNull()
        ->and(Customer::query()->create(['name' => 'New'])->tenant_id)->toBe($this->tenant->id)
        ->and(fn () => (new Customer)->forceFill(['name' => 'Smuggled', 'status' => 'active', 'tenant_id' => $other->id])->save())->toThrow(LogicException::class);

    $mine = Customer::query()->firstOrFail();
    expect(fn () => $mine->forceFill(['tenant_id' => $other->id])->save())->toThrow(LogicException::class);
});

it('restores the previous context after running code as another tenant', function (): void {
    $other = Fixtures::tenant('other.test', 'Other');

    $inside = app(TenantContext::class)->run($other->id, static fn (): string => app(TenantContext::class)->tenantId());

    expect($inside)->toBe($other->id)->and(app(TenantContext::class)->tenantId())->toBe($this->tenant->id);
});

it('installs once: installation, tenant, verified primary domain and first owner', function (): void {
    // The suite's default tenant would collide with the install's domain; install on a fresh host.
    $this->artisan('cloud-platform:install', [
        '--name' => 'Nimbus Hosting', '--domain' => 'Portal.Nimbus.test',
        '--owner-name' => 'Olga', '--owner-email' => 'olga@nimbus.test', '--owner-password' => 'long-enough-password',
    ])->assertSuccessful();

    $tenant = Tenant::query()->where('name', 'Nimbus Hosting')->firstOrFail();
    $domain = TenantDomain::query()->where('tenant_id', $tenant->id)->firstOrFail();
    expect($domain->hostname)->toBe('portal.nimbus.test')->and($domain->is_primary)->toBeTrue()->and($domain->verified_at)->not->toBeNull();

    $this->getJson('http://portal.nimbus.test/api/v1/portal/config')->assertJsonPath('data.name', 'Nimbus Hosting');
    Fixtures::as($tenant, function (): void {
        $owner = StaffUser::query()->where('email', 'olga@nimbus.test')->firstOrFail();
        expect(app(StaffUsers::class)->role($owner))->toBe('owner');
    });

    $this->artisan('cloud-platform:install', ['--name' => 'Again', '--owner-name' => 'x', '--owner-email' => 'x@x.test', '--owner-password' => 'long-enough-password'])
        ->expectsOutputToContain('already set up')->assertFailed();
});

it('keeps hostnames unique across tenants, case-insensitively', function (): void {
    $other = Fixtures::tenant('other.test', 'Other');

    expect(fn () => TenantDomain::query()->create(['tenant_id' => $other->id, 'hostname' => 'CLOUD-PLATFORM.test', 'verified_at' => Date::now()]))
        ->toThrow(UniqueConstraintViolationException::class);
});
