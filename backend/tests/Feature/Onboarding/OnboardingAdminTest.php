<?php

declare(strict_types=1);

use App\Filament\Pages\OnboardingSettings;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Livewire\Livewire;
use Modules\Customers\Contracts\CustomerOnboarding;
use Modules\Customers\Domain\Models\Customer;
use Modules\Identity\Application\PortalUsers;
use Modules\Onboarding\Application\OnboardingRules;
use Modules\Shared\Infrastructure\Audit\AuditLog;
use Tests\Support\Fixtures;

/* Provider Admin side of onboarding (Phase 14A v2): settings, progress per customer, completing it for a customer. */

beforeEach(function (): void {
    $this->owner = Fixtures::staff($this->tenant, 'owner');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('lets staff open sign-up and choose what onboarding offers', function (): void {
    $this->actingAs($this->owner, 'staff')->get('/admin/onboarding-settings')->assertOk()->assertSee('Who can create an account');

    Livewire::test(OnboardingSettings::class)->fillForm(['registration' => 'open', 'phone_required' => true, 'payment_models' => ['prepaid', 'postpaid'],
        'allowed_countries' => ['in'], 'allowed_currencies' => ['inr'], 'tickets_during_onboarding' => false, 'terms_version' => '2026-11'])->call('save');

    expect(app(OnboardingRules::class)->current())->toMatchArray(['registration' => 'open', 'phone_required' => true, 'allowed_countries' => ['IN'], 'allowed_currencies' => ['INR'], 'terms_version' => '2026-11'])
        ->and(AuditLog::query()->where('action', 'onboarding.settings_saved')->exists())->toBeTrue();
});

it('keeps onboarding settings away from staff who cannot manage customers', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'support_agent', ['email' => 'agent@acme.example']), 'staff')->get('/admin/onboarding-settings')->assertForbidden();
});

it('shows where a pending customer is stuck and lets staff complete onboarding, audited', function (): void {
    $user = Fixtures::portalUser($this->tenant, [], ['email' => 'ann@example.com', 'email_verified_at' => Date::now()]);
    $customerId = app(CustomerOnboarding::class)->createPending('individual', 'Ann Example', 'ann@example.com');
    app(PortalUsers::class)->grant($user, $customerId, 'customer_owner');
    $this->actingAs($this->owner, 'staff');

    Livewire::test(ViewCustomer::class, ['record' => $customerId])->assertActionVisible('onboarding_progress')
        ->mountAction('onboarding_progress')->assertSee('Profile')->assertSee('current');
    Livewire::test(ViewCustomer::class, ['record' => $customerId])->callAction('complete_onboarding', ['reason' => 'Billing arranged by phone']);

    expect(Customer::query()->find($customerId))->status->toBe('active')->onboarded_at->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'customer.onboarding_completed_by_staff')->sole()->changes['reason'] ?? null)->toBe('Billing arranged by phone');
    Livewire::test(ViewCustomer::class, ['record' => $customerId])->assertActionHidden('complete_onboarding');
});
