<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Modules\Billing\Application\OnboardingBilling;
use Modules\Billing\Domain\Models\BillingCustomerLink;
use Modules\Billing\Domain\Models\BillingSettings;
use Modules\Customers\Contracts\CustomerOnboarding;
use Modules\Customers\Domain\Models\Customer;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Onboarding\Application\OnboardingRules;
use Modules\Onboarding\Domain\Models\TermsAcceptance;
use Tests\Support\Fixtures;

/*
| Self-service onboarding (Phase 14A v2, ADR-0039) against CloudBill's contract v1.1 §12. CloudBill responses below are
| the documented shapes (INTEGRATION_CONTRACT_V1.md §12.1–12.7). CloudBill decides readiness; the platform follows it.
*/

function obBilling(array &$state): void
{
    $base = 'https://billing.example.test/api/v1/';
    Http::fake(static function (Request $request) use (&$state, $base) {
        $path = substr($request->url(), strlen($base));
        $path = explode('?', $path)[0];
        $state['calls'][] = $request->method().' '.$path;
        if ($state['down'] ?? false) {
            return Http::response(['title' => 'Unavailable', 'status' => 503], 503);
        }
        $account = static fn () => ['id' => 'ba_1', 'object' => 'billing_account', 'payment_model' => $state['model'], 'is_default' => true,
            'postpaid' => $state['model'] === 'postpaid' ? ['status' => $state['postpaid'], 'reason' => $state['postpaid'] === 'rejected' ? 'Trading history too short' : null, 'decided_at' => null] : null];

        return match (true) {
            $path === 'billing-setup/options' => Http::response(['data' => ['object' => 'billing_setup_options', 'payment_models' => ['prepaid', 'postpaid'], 'default_legal_entity' => true, 'countries' => [
                ['code' => 'IN', 'name' => 'India', 'subdivision_required' => true, 'tax_id_required_for_business' => true, 'subdivisions' => [['code' => 'IN-MH', 'name' => 'Maharashtra']],
                    'tax_id_types' => [['type' => 'in_gstin', 'label' => 'GSTIN', 'format' => '15 characters', 'example' => '27AAPFU0939F1ZV']]],
                ['code' => 'US', 'name' => 'United States', 'subdivision_required' => false, 'tax_id_required_for_business' => false, 'subdivisions' => [], 'tax_id_types' => []],
            ]]]),
            $path === 'pricing/currencies' => Http::response(['data' => [['object' => 'tenant_currency', 'currency' => 'INR', 'status' => 'active'], ['object' => 'tenant_currency', 'currency' => 'USD', 'status' => 'inactive']]]),
            $path === 'billing-setups' && ($request['address']['subdivision_code'] ?? null) === null => Http::response(['type' => 'about:blank', 'title' => 'Invalid', 'status' => 422, 'code' => 'validation_failed',
                'errors' => [['field' => 'address.subdivision_code', 'message' => 'Choose the state or province.']]], 422),
            $path === 'billing-setups' => (function () use (&$state, $request, $account) {
                $state['model'] = $request['billing_account']['payment_model'];
                $state['setup'] = $request->data();

                return Http::response(['data' => ['object' => 'billing_setup', 'customer' => ['id' => 'cbc_1', 'object' => 'customer'], 'address' => ['id' => 'addr_1'], 'tax_id' => null, 'billing_account' => $account()]], 201);
            })(),
            $path === 'billing-accounts/ba_1' && $request->method() === 'PATCH' => (function () use (&$state, $request, $account) {
                $state['model'] = $request['payment_model'];

                return Http::response(['data' => $account()]);
            })(),
            $path === 'billing-accounts/ba_1' => Http::response(['data' => $account()]),
            $path === 'billing-accounts/ba_1/readiness' => Http::response(['data' => ['object' => 'billing_account_readiness', 'billing_account_id' => 'ba_1', 'ready_for_service' => $state['ready'],
                'reason' => $state['ready'] ? null : ($state['model'] === 'postpaid' ? ($state['postpaid'] === 'rejected' ? 'postpaid_rejected' : 'awaiting_postpaid_approval') : 'awaiting_top_up'), 'version' => $state['version']]]),
            $path === 'billing-accounts/ba_1/wallet/top-up-links' => Http::response(['data' => ['object' => 'wallet_top_up_link', 'id' => 'l1', 'url' => 'https://billing.example.test/top-up/t/l1?signature=x',
                'amount' => ['amount' => $request['amount'], 'currency' => 'INR'], 'expires_at' => '2026-12-02T10:00:00Z']], 201),
            default => Http::response(['title' => 'Not found', 'status' => 404], 404),
        };
    });
}

function obProgress(PortalUser $user): array
{
    return test()->actingAs($user, 'sanctum')->getJson('/api/v1/onboarding')->assertOk()->json('data');
}

function obStep(array $progress, string $key): ?string
{
    return collect($progress['steps'])->firstWhere('key', $key)['status'] ?? null;
}

function obBillingBody(array $overrides = []): array
{
    return array_replace_recursive(['address' => ['line1' => '5 Marine Drive', 'city' => 'Mumbai', 'subdivision_code' => 'IN-MH', 'postal_code' => '400002', 'country_code' => 'IN'],
        'tax_id' => ['type' => 'in_gstin', 'value' => '27AAPFU0939F1ZV'], 'currency' => 'INR', 'payment_model' => 'prepaid', 'billing_email' => 'ap@globex.example'], $overrides);
}

beforeEach(function (): void {
    Mail::fake();
    $this->billing = ['calls' => [], 'model' => 'prepaid', 'postpaid' => 'pending', 'ready' => false, 'version' => 1];
    BillingSettings::query()->create(['default_policy' => 'register', 'default_preauthorization_mode' => 'price_check', 'cloudbill_url' => 'https://billing.example.test', 'cloudbill_api_key' => 'cbk_test']);
    obBilling($this->billing);
    app(OnboardingRules::class)->save(['registration' => 'open', 'phone_required' => false, 'allowed_countries' => [], 'allowed_currencies' => [],
        'payment_models' => ['prepaid', 'postpaid'], 'tickets_during_onboarding' => false, 'terms_version' => '2026-11'], null);
});

it('signs people up without revealing who already has an account, and only when the provider opens sign-up', function (): void {
    $body = ['name' => 'Ann Example', 'email' => 'ann@example.com', 'password' => 'a-strong-password-1', 'terms' => true];
    $this->postJson('/api/v1/auth/register', [...$body, 'terms' => false])->assertUnprocessable();
    $first = $this->postJson('/api/v1/auth/register', $body)->assertStatus(202)->json();
    $again = $this->postJson('/api/v1/auth/register', [...$body, 'name' => 'Someone else'])->assertStatus(202)->json();
    $this->postJson('/api/v1/auth/register', [...$body, 'email' => 'bot@example.com', 'website' => 'http://spam.example'])->assertStatus(202);

    expect($again)->toBe($first)
        ->and(PortalUser::query()->pluck('email')->all())->toBe(['ann@example.com'])
        ->and(PortalUser::query()->sole()->email_verified_at)->toBeNull()
        ->and(TermsAcceptance::query()->sole()->terms_version)->toBe('2026-11');

    app(OnboardingRules::class)->save([...app(OnboardingRules::class)->current(), 'registration' => 'invitation'], null);
    $this->getJson('/api/v1/auth/signup-settings')->assertOk()->assertJsonPath('data.registration', 'invitation');
    $this->postJson('/api/v1/auth/register', [...$body, 'email' => 'bob@example.com'])->assertForbidden()->assertJsonPath('code', 'registration_closed');
});

it('takes a business from sign-up to an unlocked portal only once billing reports it ready', function (): void {
    $user = Fixtures::portalUser($this->tenant, [], ['email' => 'ann@example.com', 'email_verified_at' => null]);
    expect(obStep(obProgress($user), 'verify_email'))->toBe('action_required');
    $this->actingAs($user, 'sanctum')->postJson('/api/v1/onboarding/account-type', ['type' => 'company'])->assertStatus(409);
    $user->forceFill(['email_verified_at' => Date::now()])->save();

    $progress = $this->actingAs($user, 'sanctum')->postJson('/api/v1/onboarding/account-type', ['type' => 'company'])->assertOk()->json('data');
    $customerId = $progress['customer']['id'];
    expect($progress['next'])->toBe('profile')->and(Customer::query()->find($customerId)->status)->toBe('pending');

    // The gate: nothing customer-scoped until onboarding completes, with a clear reason.
    $this->getJson("/api/v1/customers/{$customerId}/members")->assertForbidden()->assertJsonPath('code', 'onboarding_incomplete');
    $this->getJson("/api/v1/customers/{$customerId}/tickets")->assertForbidden()->assertJsonPath('code', 'onboarding_incomplete');

    $this->putJson('/api/v1/onboarding/profile', ['name' => 'Globex', 'country_code' => 'IN', 'timezone' => 'Asia/Kolkata', 'locale' => 'en'])
        ->assertUnprocessable()->assertJsonPath('errors.0.field', 'legal_name');
    $this->putJson('/api/v1/onboarding/profile', ['name' => 'Globex', 'legal_name' => 'Globex Technologies Pvt Ltd', 'country_code' => 'IN', 'phone' => '98765 43210',
        'timezone' => 'Asia/Kolkata', 'locale' => 'en'])->assertUnprocessable()->assertJsonPath('errors.0.message', 'Include the country code, e.g. +91 98765 43210.');
    $this->putJson('/api/v1/onboarding/profile', ['name' => 'Globex', 'legal_name' => 'Globex Technologies Pvt Ltd', 'country_code' => 'IN', 'phone' => '+91 98765 43210',
        'timezone' => 'Asia/Kolkata', 'locale' => 'en'])->assertOk()->assertJsonPath('data.next', 'billing');

    $this->getJson('/api/v1/onboarding/billing-options')->assertOk()->assertJsonPath('data.currencies', ['INR'])->assertJsonPath('data.countries.0.subdivisions.0.code', 'IN-MH');

    // CloudBill's field errors come back as this form's errors; nothing is linked.
    $body = obBillingBody();
    unset($body['address']['subdivision_code']);
    $this->postJson('/api/v1/onboarding/billing', $body)->assertUnprocessable()->assertJsonPath('errors.0.field', 'address.subdivision_code');
    expect(BillingCustomerLink::query()->count())->toBe(0);

    $progress = $this->postJson('/api/v1/onboarding/billing', obBillingBody())->assertOk()->json('data');
    expect($progress['next'])->toBe('payment')->and(obStep($progress, 'payment'))->toBe('action_required')
        ->and($this->billing['setup']['customer'])->toMatchArray(['type' => 'business', 'legal_name' => 'Globex Technologies Pvt Ltd', 'display_name' => 'Globex', 'external_id' => $customerId, 'country_code' => 'IN', 'phone' => '+919876543210'])
        ->and(BillingCustomerLink::query()->sole())->toMatchArray(['customer_id' => $customerId, 'cloudbill_customer_id' => 'cbc_1', 'billing_account_id' => 'ba_1', 'source' => 'onboarding']);

    // Submitting again never creates a second billing customer.
    $this->postJson('/api/v1/onboarding/billing', obBillingBody())->assertOk();
    expect(collect($this->billing['calls'])->filter(fn (string $c) => $c === 'POST billing-setups')->count())->toBe(2); // the refused one and the accepted one

    $this->postJson('/api/v1/onboarding/top-up', ['amount' => '500'])->assertCreated()->assertJsonPath('data.url', 'https://billing.example.test/top-up/t/l1?signature=x');
    Date::setTestNow(Date::now()->addSeconds(10));
    expect(obProgress($user)['status'])->toBe('in_progress'); // returning from the payment page proves nothing

    $this->billing['ready'] = true;
    $this->billing['version'] = 2;
    Date::setTestNow(Date::now()->addSeconds(10));
    $done = obProgress($user);
    expect($done['status'])->toBe('complete')->and($done['customer']['status'])->toBe('active')->and($done['customer']['onboarded_at'])->not->toBeNull();
    $this->getJson("/api/v1/customers/{$customerId}/members")->assertOk();
});

it('waits for the credit decision on postpaid, and lets a rejected customer switch to prepaid', function (): void {
    $user = Fixtures::portalUser($this->tenant, [], ['email' => 'ann@example.com', 'email_verified_at' => Date::now()]);
    $this->actingAs($user, 'sanctum')->postJson('/api/v1/onboarding/account-type', ['type' => 'individual'])->assertOk();
    $this->putJson('/api/v1/onboarding/profile', ['name' => 'Ann Example', 'country_code' => 'IN', 'timezone' => 'Asia/Kolkata', 'locale' => 'en'])->assertOk();

    $progress = $this->postJson('/api/v1/onboarding/billing', obBillingBody(['payment_model' => 'postpaid', 'tax_id' => ['value' => '']]))->assertOk()->json('data');
    expect(obStep($progress, 'payment'))->toBe('waiting')->and($this->billing['setup']['customer']['type'])->toBe('individual')->and($this->billing['setup']['tax_id'])->toBeNull();
    $this->postJson('/api/v1/onboarding/top-up', ['amount' => '500'])->assertStatus(409);

    $this->billing['postpaid'] = 'rejected';
    $this->billing['version'] = 2;
    Date::setTestNow(Date::now()->addSeconds(10));
    $rejected = obProgress($user);
    expect(obStep($rejected, 'payment'))->toBe('rejected')->and(collect($rejected['steps'])->firstWhere('key', 'payment')['reason'])->toBe('Trading history too short');

    Date::setTestNow(Date::now()->addSeconds(10));
    $switched = $this->postJson('/api/v1/onboarding/payment-model', ['payment_model' => 'prepaid'])->assertOk()->json('data');
    expect(obStep($switched, 'payment'))->toBe('action_required')->and($this->billing['calls'])->toContain('PATCH billing-accounts/ba_1');
});

it('finishes onboarding from billing\'s webhook, ignoring late and repeated events', function (): void {
    $user = Fixtures::portalUser($this->tenant, [], ['email' => 'ann@example.com', 'email_verified_at' => Date::now()]);
    $this->actingAs($user, 'sanctum')->postJson('/api/v1/onboarding/account-type', ['type' => 'individual'])->assertOk();
    $this->putJson('/api/v1/onboarding/profile', ['name' => 'Ann Example', 'country_code' => 'IN', 'timezone' => 'Asia/Kolkata', 'locale' => 'en'])->assertOk();
    $customerId = $this->postJson('/api/v1/onboarding/billing', obBillingBody(['tax_id' => ['value' => '']]))->assertOk()->json('data.customer.id');

    $webhooks = app(OnboardingBilling::class);
    $webhooks->received('billing_account.readiness_changed', ['billing_account_id' => 'ba_1', 'ready_for_service' => true, 'reason' => null, 'version' => 3]);
    expect(Customer::query()->find($customerId)->status)->toBe('active');

    $webhooks->received('billing_account.readiness_changed', ['billing_account_id' => 'ba_1', 'ready_for_service' => false, 'reason' => 'awaiting_top_up', 'version' => 2]); // late
    $webhooks->received('billing_account.readiness_changed', ['billing_account_id' => 'unknown', 'ready_for_service' => false, 'reason' => 'account_closed', 'version' => 9]);
    expect(BillingCustomerLink::query()->sole()->ready_for_service)->toBeTrue();
});

it('keeps the entries when billing is down and continues once it is back', function (): void {
    $user = Fixtures::portalUser($this->tenant, [], ['email' => 'ann@example.com', 'email_verified_at' => Date::now()]);
    $this->actingAs($user, 'sanctum')->postJson('/api/v1/onboarding/account-type', ['type' => 'individual'])->assertOk();
    $this->putJson('/api/v1/onboarding/profile', ['name' => 'Ann Example', 'country_code' => 'IN', 'timezone' => 'Asia/Kolkata', 'locale' => 'en'])->assertOk();

    $this->billing['down'] = true;
    $this->postJson('/api/v1/onboarding/billing', obBillingBody(['tax_id' => ['value' => '']]))->assertStatus(503)->assertJsonPath('code', 'billing_unavailable');
    expect(BillingCustomerLink::query()->count())->toBe(0);

    $this->billing['down'] = false;
    cache()->flush();
    $this->postJson('/api/v1/onboarding/billing', obBillingBody(['tax_id' => ['value' => '']]))->assertOk();
    expect(BillingCustomerLink::query()->count())->toBe(1);
});

it('never locks out customers set up by staff, and lets invited members skip the billing steps', function (): void {
    $customer = Fixtures::customer($this->tenant, 'Existing Ltd');
    $member = Fixtures::portalUser($this->tenant, [$customer->id => 'customer_owner'], ['email_verified_at' => Date::now()]);
    $this->actingAs($member, 'sanctum')->getJson("/api/v1/customers/{$customer->id}/members")->assertOk();

    $progress = obProgress($member);
    expect($progress['status'])->toBe('complete')->and(array_column($progress['steps'], 'key'))->toBe(['verify_email']);
});

it('lets staff complete onboarding for a customer, and opens support during onboarding only when allowed', function (): void {
    $user = Fixtures::portalUser($this->tenant, [], ['email' => 'ann@example.com', 'email_verified_at' => Date::now()]);
    $customerId = $this->actingAs($user, 'sanctum')->postJson('/api/v1/onboarding/account-type', ['type' => 'individual'])->assertOk()->json('data.customer.id');

    app(OnboardingRules::class)->save([...app(OnboardingRules::class)->current(), 'tickets_during_onboarding' => true], null);
    $this->getJson("/api/v1/customers/{$customerId}/tickets")->assertOk();
    $this->getJson("/api/v1/customers/{$customerId}/members")->assertForbidden();

    app(CustomerOnboarding::class)->markOnboarded($customerId, Fixtures::staff($this->tenant));
    $this->getJson("/api/v1/customers/{$customerId}/members")->assertOk();
    expect(Customer::query()->find($customerId)->onboarded_at)->not->toBeNull();
});

it('keeps each tenant\'s sign-ups to itself', function (): void {
    $user = Fixtures::portalUser($this->tenant, [], ['email' => 'ann@example.com', 'email_verified_at' => Date::now()]);
    $customerId = $this->actingAs($user, 'sanctum')->postJson('/api/v1/onboarding/account-type', ['type' => 'individual'])->assertOk()->json('data.customer.id');
    $other = Fixtures::tenant('other-cloud.test', 'Other');
    $outsider = Fixtures::portalUser($other, [], ['email' => 'eve@example.com', 'email_verified_at' => Date::now()]);

    expect(Fixtures::as($other, fn () => Customer::query()->find($customerId)))->toBeNull();
    $this->actingAs($outsider, 'sanctum')->getJson('http://other-cloud.test/api/v1/onboarding')->assertOk()->assertJsonPath('data.customer', null);
});
