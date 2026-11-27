<?php

declare(strict_types=1);

use App\Filament\Resources\Customers\Pages\CreateCustomer;
use Illuminate\Database\QueryException;
use Livewire\Livewire;
use Modules\Customers\Domain\Models\Customer;
use Modules\Identity\Application\PortalUsers;
use Tests\Support\Fixtures;

/*
| Customer-level boundaries (docs/MULTI_TENANCY.md §4.3): portal users see only customers they are members of,
| with the role in *that* customer deciding; other customers and other tenants look like they do not exist.
*/

beforeEach(function (): void {
    $this->mine = Fixtures::customer($this->tenant, 'Alpha');
    $this->also = Fixtures::customer($this->tenant, 'Beta');
    $this->notMine = Fixtures::customer($this->tenant, 'Gamma');
    $this->user = Fixtures::portalUser($this->tenant, [$this->mine->id => 'customer_owner', $this->also->id => 'customer_member']);
});

it('lists only the user\'s customers', function (): void {
    $this->actingAs($this->user, 'portal')->getJson('/api/v1/customers')
        ->assertOk()
        ->assertJsonPath('data.*.name', ['Alpha', 'Beta']);
});

it('shows a member customer and hides every other one as 404', function (): void {
    $other = Fixtures::tenant('other.test', 'Other');
    $foreign = Fixtures::customer($other, 'Foreign');

    $this->actingAs($this->user, 'portal');
    $this->getJson("/api/v1/customers/{$this->mine->id}")->assertOk()->assertJsonPath('data.name', 'Alpha');
    $this->getJson("/api/v1/customers/{$this->notMine->id}")->assertNotFound()->assertJsonPath('code', 'not_found');
    $this->getJson("/api/v1/customers/{$foreign->id}")->assertNotFound();
});

it('applies the role per customer, never across customers', function (): void {
    $this->actingAs($this->user, 'portal');

    expect($this->user->can('customer.view', $this->mine))->toBeTrue()
        ->and($this->user->can('customer.view', $this->notMine))->toBeFalse()
        ->and($this->user->can('customers.view'))->toBeFalse()   // staff permission, never for portal users
        ->and($this->user->can('customer.view'))->toBeFalse();   // portal permissions need a customer
});

it('loses access immediately when the membership is revoked', function (): void {
    app(PortalUsers::class)->revoke($this->user, $this->mine->id);

    $this->actingAs($this->user, 'portal')->getJson("/api/v1/customers/{$this->mine->id}")->assertNotFound();
    expect($this->user->can('customer.view', $this->mine))->toBeFalse();
});

it('limits API tokens to their abilities, never beyond the user\'s role', function (): void {
    $viewer = $this->user->createToken('viewer', ['customer.view'])->plainTextToken;
    $nothing = $this->user->createToken('nothing', [])->plainTextToken;

    $this->withToken($viewer)->getJson("/api/v1/customers/{$this->mine->id}")->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withToken($nothing)->getJson("/api/v1/customers/{$this->mine->id}")->assertNotFound();
    $this->app['auth']->forgetGuards();
    $this->withToken($nothing)->getJson('/api/v1/customers')->assertOk()->assertJsonCount(0, 'data');
});

it('makes cross-tenant memberships impossible in the database', function (): void {
    $foreign = Fixtures::customer(Fixtures::tenant('other.test', 'Other'), 'Foreign');

    expect(fn () => app(PortalUsers::class)->grant($this->user, $foreign->id, 'customer_member'))
        ->toThrow(QueryException::class);
});

it('lets staff with customers.manage add customers and read-only staff only look', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'admin'), 'staff');
    Livewire::test(CreateCustomer::class)->fillForm(['name' => 'Initech', 'status' => 'active'])->call('create')->assertHasNoFormErrors();
    expect(Customer::query()->where('name', 'Initech')->exists())->toBeTrue();

    $this->flushSession();
    $readOnly = Fixtures::staff($this->tenant, 'read_only');
    $this->actingAs($readOnly, 'staff')->get('/admin/customers')->assertOk();
    $this->actingAs($readOnly, 'staff')->get('/admin/customers/create')->assertForbidden();
});
