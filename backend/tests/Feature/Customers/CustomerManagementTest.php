<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Modules\Customers\Application\Customers;
use Modules\Customers\Domain\Models\Customer;
use Modules\Licensing\Contracts\Entitlements;
use Modules\Licensing\Domain\EntitlementLimitReached;
use Modules\Licensing\Infrastructure\UnlicensedEntitlements;
use Modules\Shared\Infrastructure\Audit\AuditLog;
use Tests\Support\Fixtures;

/*
| Operational customer management (Phase 6): profile, status, contacts, reseller ownership, history.
*/

function history(Customer $customer): array
{
    return AuditLog::query()->where('subject_type', 'customer')->where('subject_id', $customer->id)->orderBy('created_at')->orderBy('id')->pluck('action')->all();
}

it('creates a customer with an operational profile and records it in its history', function (): void {
    $customer = app(Customers::class)->create(['name' => 'Globex', 'type' => 'company', 'reference' => 'C-1001', 'email' => 'ops@globex.test', 'country_code' => 'IN']);

    expect($customer->status)->toBe(Customer::STATUS_ACTIVE)
        ->and($customer->reference)->toBe('C-1001')
        ->and(history($customer))->toBe(['customer.created']);
});

it('validates the profile and keeps references unique per tenant, case-insensitively', function (): void {
    app(Customers::class)->create(['name' => 'Globex', 'reference' => 'C-1']);

    expect(fn () => app(Customers::class)->create(['name' => 'Other', 'reference' => 'c-1']))->toThrow(ValidationException::class)
        ->and(fn () => app(Customers::class)->create(['name' => '']))->toThrow(ValidationException::class)
        ->and(fn () => app(Customers::class)->create(['name' => 'X', 'country_code' => 'India']))->toThrow(ValidationException::class)
        ->and(Fixtures::as(Fixtures::tenant('other.test', 'Other'), fn () => app(Customers::class)->create(['name' => 'Twin', 'reference' => 'C-1'])->reference))->toBe('C-1');
});

it('suspends and reactivates with a reason, and closes for good', function (): void {
    $customer = Fixtures::customer($this->tenant, 'Globex');
    $service = app(Customers::class);

    expect(fn () => $service->setStatus($customer, Customer::STATUS_SUSPENDED))->toThrow(ValidationException::class);

    $service->setStatus($customer, Customer::STATUS_SUSPENDED, 'Unpaid support contract');
    $service->setStatus($customer, Customer::STATUS_ACTIVE);
    $service->setStatus($customer, Customer::STATUS_CLOSED, 'Left');

    expect($customer->refresh()->status)->toBe(Customer::STATUS_CLOSED)->and($customer->closed_at)->not->toBeNull()
        ->and(fn () => $service->setStatus($customer, Customer::STATUS_ACTIVE))->toThrow(ValidationException::class)
        ->and(AuditLog::query()->where('subject_id', $customer->id)->where('action', 'customer.status_changed')->count())->toBe(3);
});

it('assigns customers to resellers of the same tenant only', function (): void {
    $customer = Fixtures::customer($this->tenant, 'Globex');
    $reseller = Fixtures::reseller($this->tenant, 'Partner A');
    $foreign = Fixtures::reseller(Fixtures::tenant('other.test', 'Other'), 'Foreign Partner');

    app(Customers::class)->assignReseller($customer, $reseller->id);
    expect($customer->refresh()->reseller_id)->toBe($reseller->id);

    expect(fn () => app(Customers::class)->assignReseller($customer, $foreign->id))->toThrow(ValidationException::class);

    app(Customers::class)->assignReseller($customer, null);
    expect($customer->refresh()->reseller_id)->toBeNull()
        ->and(AuditLog::query()->where('subject_id', $customer->id)->where('action', 'customer.reseller_changed')->count())->toBe(2);
});

it('keeps one primary contact per customer', function (): void {
    $customer = Fixtures::customer($this->tenant);
    $service = app(Customers::class);

    $first = $service->addContact($customer, ['name' => 'Ann', 'email' => 'ann@x.test', 'role' => 'primary', 'is_primary' => true]);
    $service->addContact($customer, ['name' => 'Bob', 'phone' => '+91 1', 'role' => 'technical', 'is_primary' => true]);

    expect($first->refresh()->is_primary)->toBeFalse()
        ->and($customer->contacts()->where('is_primary', true)->value('name'))->toBe('Bob')
        ->and(fn () => $service->addContact($customer, ['name' => 'No way to reach', 'role' => 'other']))->toThrow(ValidationException::class);
});

it('builds an operational history from every change, including memberships', function (): void {
    $customer = app(Customers::class)->create(['name' => 'Globex']);
    app(Customers::class)->update($customer, ['name' => 'Globex Ltd']);
    app(Customers::class)->addContact($customer, ['name' => 'Ann', 'email' => 'a@x.test', 'role' => 'technical']);
    Fixtures::portalUser($this->tenant, [$customer->id => 'customer_member']);

    expect(history($customer))->toBe(['customer.created', 'customer.updated', 'customer.contact_added', 'customer.member_granted']);
});

it('respects the licence limit for customers', function (): void {
    app()->instance(Entitlements::class, new UnlicensedEntitlements);

    expect(fn () => app(Customers::class)->create(['name' => 'Globex']))->toThrow(EntitlementLimitReached::class);
});
