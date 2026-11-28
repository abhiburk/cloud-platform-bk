<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Modules\Customers\Application\Customers;
use Modules\Customers\Application\Resellers;
use Modules\Customers\Domain\Models\Reseller;
use Modules\Identity\Application\PortalUsers;
use Tests\Support\Fixtures;

/*
| Reseller access boundaries (Phase 6): reseller users reach exactly the customers their active reseller owns.
*/

beforeEach(function (): void {
    $this->partnerA = Fixtures::reseller($this->tenant, 'Partner A');
    $this->partnerB = Fixtures::reseller($this->tenant, 'Partner B');
    $this->a1 = Fixtures::customer($this->tenant, 'A-One', $this->partnerA->id);
    $this->a2 = Fixtures::customer($this->tenant, 'A-Two', $this->partnerA->id);
    $this->b1 = Fixtures::customer($this->tenant, 'B-One', $this->partnerB->id);
    $this->direct = Fixtures::customer($this->tenant, 'Direct');
    $this->agent = Fixtures::resellerUser($this->tenant, $this->partnerA->id, 'reseller_agent');
    $this->admin = Fixtures::resellerUser($this->tenant, $this->partnerA->id, 'reseller_admin');
});

it('lists exactly the reseller\'s customers', function (): void {
    $this->actingAs($this->agent, 'portal')->getJson('/api/v1/customers')
        ->assertOk()->assertJsonPath('data.*.name', ['A-One', 'A-Two']);
});

it('hides other resellers\' and direct customers as 404', function (): void {
    $this->actingAs($this->agent, 'portal');

    $this->getJson("/api/v1/customers/{$this->a1->id}")->assertOk();
    $this->getJson("/api/v1/customers/{$this->b1->id}")->assertNotFound();
    $this->getJson("/api/v1/customers/{$this->direct->id}")->assertNotFound();
});

it('applies the reseller role: agents view, admins also update', function (): void {
    $this->actingAs($this->agent, 'portal')->patchJson("/api/v1/customers/{$this->a1->id}", ['name' => 'Renamed'])->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->actingAs($this->admin, 'portal')->patchJson("/api/v1/customers/{$this->a1->id}", ['name' => 'Renamed'])
        ->assertOk()->assertJsonPath('data.name', 'Renamed');
});

it('ends access when the reseller is suspended, and when a customer moves away', function (): void {
    app(Customers::class)->assignReseller($this->a2, $this->partnerB->id);
    $this->actingAs($this->agent, 'portal')->getJson("/api/v1/customers/{$this->a2->id}")->assertNotFound();

    app(Resellers::class)->setStatus($this->partnerA, Reseller::STATUS_SUSPENDED, 'Contract paused');
    $this->getJson('/api/v1/customers')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/customers/{$this->a1->id}")->assertNotFound();
    $this->getJson('/api/v1/resellers')->assertOk()->assertJsonCount(0, 'data');
});

it('shows the user\'s own reseller only', function (): void {
    $this->actingAs($this->agent, 'portal');

    $this->getJson('/api/v1/resellers')->assertOk()->assertJsonPath('data.*.name', ['Partner A']);
    $this->getJson("/api/v1/resellers/{$this->partnerB->id}")->assertNotFound();
    $this->getJson('/api/v1/me')->assertOk()
        ->assertJsonPath('data.reseller_memberships.0.reseller_id', $this->partnerA->id)
        ->assertJsonPath('data.reseller_memberships.0.roles', ['reseller_agent']);
});

it('never lets a customer user see sibling customers of the same reseller', function (): void {
    $member = Fixtures::portalUser($this->tenant, [$this->a1->id => 'customer_owner']);

    $this->actingAs($member, 'portal')->getJson('/api/v1/customers')->assertJsonPath('data.*.name', ['A-One']);
    $this->getJson("/api/v1/customers/{$this->a2->id}")->assertNotFound();
    $this->getJson('/api/v1/resellers')->assertJsonCount(0, 'data');
});

it('keeps resellers and their customers inside their tenant', function (): void {
    $other = Fixtures::tenant('other.test', 'Other');
    $foreignPartner = Fixtures::reseller($other, 'Partner A');
    $foreignCustomer = Fixtures::customer($other, 'Foreign', $foreignPartner->id);

    $this->actingAs($this->admin, 'portal')->getJson("/api/v1/customers/{$foreignCustomer->id}")->assertNotFound();
    expect(fn () => app(PortalUsers::class)->grantReseller($this->agent, $foreignPartner->id, 'reseller_agent'))
        ->toThrow(QueryException::class);
});
