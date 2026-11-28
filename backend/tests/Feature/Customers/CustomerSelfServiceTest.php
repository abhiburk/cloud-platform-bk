<?php

declare(strict_types=1);

use Modules\Customers\Application\Customers;
use Modules\Customers\Domain\Models\Customer;
use Tests\Support\Fixtures;

/*
| Customer self-service in the portal API (Phase 6): profile, contacts, members — by role, per customer.
*/

beforeEach(function (): void {
    $this->customer = Fixtures::customer($this->tenant, 'Globex');
    app(Customers::class)->update($this->customer, ['name' => 'Globex', 'notes' => 'Provider-only note']);
    $this->owner = Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_owner'], ['name' => 'Olga Owner']);
    $this->member = Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_member'], ['name' => 'Max Member']);
    $this->billing = Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_billing']);
});

it('shows the profile without internal provider notes', function (): void {
    $response = $this->actingAs($this->member, 'portal')->getJson("/api/v1/customers/{$this->customer->id}")->assertOk();

    expect($response->json('data'))->not->toHaveKey('notes')->and($response->getContent())->not->toContain('Provider-only note');
});

it('lets owners update the profile, but not members; provider-managed fields stay out of reach', function (): void {
    $this->actingAs($this->member, 'portal')->patchJson("/api/v1/customers/{$this->customer->id}", ['phone' => '+91 2'])->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->actingAs($this->owner, 'portal')
        ->patchJson("/api/v1/customers/{$this->customer->id}", ['phone' => '+91 2', 'reference' => 'HACK', 'status' => 'active', 'reseller_id' => null])
        ->assertOk()->assertJsonPath('data.phone', '+91 2')->assertJsonPath('data.reference', null);
});

it('manages contacts by role', function (): void {
    $this->actingAs($this->owner, 'portal');
    $id = $this->postJson("/api/v1/customers/{$this->customer->id}/contacts", ['name' => 'Ann', 'email' => 'ann@globex.test', 'role' => 'technical'])
        ->assertCreated()->json('data.id');
    $this->patchJson("/api/v1/customers/{$this->customer->id}/contacts/{$id}", ['name' => 'Ann B', 'email' => 'ann@globex.test', 'role' => 'technical'])->assertOk();

    $this->app['auth']->forgetGuards();
    $this->actingAs($this->member, 'portal');
    $this->getJson("/api/v1/customers/{$this->customer->id}/contacts")->assertOk()->assertJsonPath('data.0.name', 'Ann B');
    $this->deleteJson("/api/v1/customers/{$this->customer->id}/contacts/{$id}")->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->actingAs($this->owner, 'portal')->deleteJson("/api/v1/customers/{$this->customer->id}/contacts/{$id}")->assertNoContent();
});

it('lists members for roles that may see them', function (): void {
    $this->actingAs($this->member, 'portal')->getJson("/api/v1/customers/{$this->customer->id}/members")
        ->assertOk()->assertJsonCount(3, 'data')->assertJsonFragment(['name' => 'Olga Owner', 'roles' => ['customer_owner']]);

    $this->app['auth']->forgetGuards();
    $this->actingAs($this->billing, 'portal')->getJson("/api/v1/customers/{$this->customer->id}/members")->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->actingAs(Fixtures::portalUser($this->tenant), 'portal')->getJson("/api/v1/customers/{$this->customer->id}/members")->assertNotFound();
});

it('makes suspended customers read-only and closed customers unreachable', function (): void {
    app(Customers::class)->setStatus($this->customer, Customer::STATUS_SUSPENDED, 'Review');

    $this->actingAs($this->owner, 'portal');
    $this->getJson("/api/v1/customers/{$this->customer->id}")->assertOk()->assertJsonPath('data.status', 'suspended');
    $this->patchJson("/api/v1/customers/{$this->customer->id}", ['phone' => '1'])->assertForbidden();

    app(Customers::class)->setStatus($this->customer, Customer::STATUS_CLOSED, 'Left');
    $this->getJson("/api/v1/customers/{$this->customer->id}")->assertNotFound();
    $this->getJson('/api/v1/customers')->assertJsonCount(0, 'data');
});

it('limits API tokens to their abilities for writes too', function (): void {
    $readOnly = $this->owner->createToken('ro', ['customer.view'])->plainTextToken;

    $this->withToken($readOnly)->getJson("/api/v1/customers/{$this->customer->id}")->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withToken($readOnly)->patchJson("/api/v1/customers/{$this->customer->id}", ['phone' => '1'])->assertForbidden();
});
