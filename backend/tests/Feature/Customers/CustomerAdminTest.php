<?php

declare(strict_types=1);

use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Customers\RelationManagers\MembersRelationManager;
use App\Filament\Resources\Resellers\Pages\CreateReseller;
use App\Filament\Support\HistoryRelationManager;
use Livewire\Livewire;
use Modules\Customers\Domain\Models\Customer;
use Modules\Customers\Domain\Models\Reseller;
use Tests\Support\Fixtures;

/*
| Provider Admin: customers and resellers, by staff permission.
*/

it('lets admins create customers with a reseller, and resellers', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'admin'), 'staff');

    Livewire::test(CreateReseller::class)->fillForm(['name' => 'Partner A', 'email' => 'a@partner.test'])->call('create')->assertHasNoFormErrors();
    $reseller = Reseller::query()->where('name', 'Partner A')->firstOrFail();

    Livewire::test(CreateCustomer::class)
        ->fillForm(['name' => 'Globex', 'type' => 'company', 'reference' => 'C-9', 'reseller_id' => $reseller->id])
        ->call('create')->assertHasNoFormErrors();

    expect(Customer::query()->where('name', 'Globex')->value('reseller_id'))->toBe($reseller->id);
});

it('suspends a customer from the list with a reason', function (): void {
    $customer = Fixtures::customer($this->tenant, 'Globex');
    $this->actingAs(Fixtures::staff($this->tenant, 'admin'), 'staff');

    Livewire::test(ListCustomers::class)->callTableAction('suspend', $customer, ['reason' => 'Abuse report'])->assertHasNoTableActionErrors();

    expect($customer->refresh()->status)->toBe(Customer::STATUS_SUSPENDED);
});

it('shows a customer\'s users, provider accounts and history to staff who may see them', function (): void {
    $customer = Fixtures::customer($this->tenant, 'Globex');
    Fixtures::portalUser($this->tenant, [$customer->id => 'customer_owner'], ['email' => 'owner@globex.test']);
    $this->actingAs(Fixtures::staff($this->tenant, 'read_only'), 'staff');

    $this->get("/admin/customers/{$customer->id}")->assertOk()->assertSee('Globex');

    // Relation tabs load lazily; test them as the components they are.
    Livewire::test(MembersRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
        ->assertSee('owner@globex.test')->assertTableActionHidden('grant');
    Livewire::test(HistoryRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
        ->assertSee('customer.member_granted');
});

it('limits reseller screens by permission', function (): void {
    $readOnly = Fixtures::staff($this->tenant, 'read_only');
    $this->actingAs($readOnly, 'staff')->get('/admin/resellers')->assertOk();
    $this->actingAs($readOnly, 'staff')->get('/admin/resellers/create')->assertForbidden();
});
