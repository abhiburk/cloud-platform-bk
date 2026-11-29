<?php

declare(strict_types=1);

namespace Modules\Onboarding\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Billing\Contracts\BillingOnboarding;
use Modules\Billing\Contracts\Data\BillingReadiness;
use Modules\Billing\Contracts\Exceptions\BillingRefused;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;
use Modules\Customers\Contracts\CustomerOnboarding;
use Modules\Identity\Contracts\PortalSignUp;
use Modules\Onboarding\Domain\BillingTemporarilyUnavailable;
use Modules\Onboarding\Domain\StepNotAvailable;
use Modules\Platform\Contracts\PortalUrls;
use Modules\Shared\Contracts\CustomerNotifier;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;

/**
 * The self-service onboarding journey (Phase 14A v2, ADR-0039). Progress is worked out from facts each time — the
 * user (email verified), the customer (type, profile, status) and billing's answer (account, credit decision,
 * readiness) — so it cannot drift. The customer becomes active only when every step is complete and billing reports
 * it ready for service.
 *
 * Steps: verify_email → account_type → profile → billing → payment. Billing steps are omitted when no billing engine
 * is connected. Invited members of an existing customer only verify their email.
 */
final readonly class Journey
{
    public function __construct(
        private PortalSignUp $users,
        private CustomerOnboarding $customers,
        private BillingOnboarding $billing,
        private OnboardingRules $rules,
        private CustomerNotifier $notifier,
        private PortalUrls $urls,
        private Audit $audit,
    ) {}

    /** @return array<string, mixed> the progress document (GET /onboarding) */
    public function progress(string $userId, bool $refresh = true): array
    {
        $user = $this->users->account($userId) ?? throw new StepNotAvailable;
        $customerId = $this->customerOf($userId);
        $customer = $customerId === null ? null : $this->customers->profile($customerId);
        $billingUsed = $this->billing->available();
        $readiness = $customer !== null && $customer['status'] === 'pending' && $billingUsed ? $this->billing->readiness($customer['id'], $refresh) : null;

        if ($customer !== null && $customer['status'] === 'pending' && $user['email_verified'] && $this->profileComplete($customer) && (! $billingUsed || $readiness?->readyForService === true)) {
            $this->complete($customer['id']);
            $customer = $this->customers->profile($customer['id']);
        }

        $member = $customerId === null && $this->users->memberships($userId) !== [];
        $done = $customer !== null && $customer['status'] !== 'pending';
        $steps = [['key' => 'verify_email', ...($user['email_verified'] ? self::step('complete') : self::step('action_required', 'Open the link we emailed to '.$user['email'].'.'))]];
        if (! $member) {
            $steps[] = ['key' => 'account_type', ...self::step($customer !== null ? 'complete' : 'upcoming')];
            $steps[] = ['key' => 'profile', ...self::step($customer !== null && $this->profileComplete($customer) ? 'complete' : 'upcoming')];
            if ($billingUsed) {
                $steps[] = ['key' => 'billing', ...self::step($done || $readiness !== null ? 'complete' : 'upcoming')];
                $steps[] = ['key' => 'payment', ...($done ? self::step('complete') : $this->paymentStep($readiness))];
            }
        }
        $steps = self::markCurrent($steps);
        $next = collect($steps)->first(static fn (array $s): bool => $s['status'] !== 'complete');

        return [
            'object' => 'onboarding',
            'status' => $next === null ? 'complete' : 'in_progress',
            'next' => $next['key'] ?? null,
            'steps' => $steps,
            'user' => $user,
            'customer' => $customer,
            'billing' => $readiness === null ? null : ['payment_model' => $readiness->paymentModel, 'postpaid_status' => $readiness->postpaidStatus,
                'postpaid_reason' => $readiness->postpaidReason, 'ready_for_service' => $readiness->readyForService, 'reason' => $readiness->reason],
            'settings' => array_intersect_key($this->rules->current(), array_flip(['phone_required', 'payment_models', 'tickets_during_onboarding'])),
        ];
    }

    /** Step 3: Individual or Business. Creates the pending customer, with the user as owner. */
    public function chooseAccountType(string $userId, string $type): void
    {
        Validator::make(['type' => $type], ['type' => ['required', Rule::in(['company', 'individual'])]])->validate();
        $user = $this->users->account($userId) ?? throw new StepNotAvailable;
        if (! $user['email_verified']) {
            throw new StepNotAvailable;
        }
        DB::transaction(function () use ($userId, $user, $type): void {
            $existing = $this->customerOf($userId);
            if ($existing !== null) {
                if ($this->billing->readiness($existing) !== null) {
                    throw new StepNotAvailable; // billing already set up for this account type
                }
                $this->customers->updateProfile($existing, ['type' => $type]);

                return;
            }
            $customerId = $this->customers->createPending($type, $user['name'], $user['email']);
            $this->users->grantOwner($userId, $customerId);
            $this->audit->recordFor('customer', $customerId, 'onboarding.account_type_chosen', ['type' => $type]);
        });
    }

    /**
     * Step 4: who the customer is. Individual: display name, country, phone, time zone, language. Business adds the
     * legal name.
     *
     * @param  array<string, mixed>  $input
     */
    public function saveProfile(string $userId, array $input): void
    {
        $customerId = $this->customerOf($userId) ?? throw new StepNotAvailable;
        $customer = $this->customers->profile($customerId) ?? throw new StepNotAvailable;
        $rules = $this->rules->current();
        $input['phone'] = self::phone($input['phone'] ?? null);
        $valid = Scalar::map(Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => [$customer['type'] === 'company' ? 'required' : 'nullable', 'string', 'max:255'],
            'country_code' => ['required', 'string', 'size:2', 'alpha', ...($rules['allowed_countries'] === [] ? [] : [Rule::in($rules['allowed_countries'])])],
            'phone' => [$rules['phone_required'] ? 'required' : 'nullable', 'string', self::PHONE_RULE],
            'timezone' => ['required', 'timezone:all'],
            'locale' => ['required', 'string', 'max:10'],
        ], ['phone.regex' => self::PHONE_MESSAGE, 'country_code.in' => 'Sign-up is not available in this country.'], ['legal_name' => 'registered company name', 'country_code' => 'country', 'timezone' => 'time zone', 'locale' => 'language'])->validate());

        DB::transaction(function () use ($userId, $customerId, $customer, $valid): void {
            $phone = Scalar::nullableString($valid['phone'] ?? null);
            $this->customers->updateProfile($customerId, ['name' => Scalar::string($valid['name']), 'legal_name' => $customer['type'] === 'company' ? Scalar::nullableString($valid['legal_name'] ?? null) : null,
                'country_code' => Scalar::string($valid['country_code']), 'phone' => $phone]);
            $this->users->updateAccount($userId, ['phone' => $phone, 'timezone' => Scalar::string($valid['timezone']), 'locale' => Scalar::string($valid['locale'])]);
        });
    }

    /**
     * What the billing form may offer: billing's countries, currencies and payment models, narrowed to the provider's
     * choices.
     *
     * @return array{countries: list<array<string, mixed>>, currencies: list<string>, payment_models: list<string>}
     */
    public function billingOptions(): array
    {
        try {
            $options = $this->billing->options();
        } catch (BillingUnavailable) {
            throw new BillingTemporarilyUnavailable;
        }
        $rules = $this->rules->current();

        return [
            'countries' => array_values(array_filter($options['countries'], static fn (array $c): bool => $rules['allowed_countries'] === [] || in_array($c['code'] ?? null, $rules['allowed_countries'], true))),
            'currencies' => array_values(array_filter($options['currencies'], static fn (string $c): bool => $rules['allowed_currencies'] === [] || in_array($c, $rules['allowed_currencies'], true))),
            'payment_models' => array_values(array_intersect($rules['payment_models'], $options['payment_models'])),
        ];
    }

    /**
     * Step 5: billing details and payment mode. Billing creates the billing customer and default billing account in
     * one idempotent call; its field errors come back as this form's errors. Nothing is stored here when billing
     * refuses or is down: the form keeps the entries.
     *
     * @param  array<string, mixed>  $input
     */
    public function setUpBilling(string $userId, array $input): void
    {
        $customerId = $this->customerOf($userId) ?? throw new StepNotAvailable;
        $customer = $this->customers->profile($customerId) ?? throw new StepNotAvailable;
        $user = $this->users->account($userId) ?? throw new StepNotAvailable;
        if (! $this->profileComplete($customer) || ! $this->billing->available()) {
            throw new StepNotAvailable;
        }
        $options = $this->billingOptions();
        $valid = Scalar::map(Validator::make($input, [
            'address' => ['required', 'array'],
            'address.line1' => ['required', 'string', 'max:255'],
            'address.line2' => ['nullable', 'string', 'max:255'],
            'address.city' => ['required', 'string', 'max:100'],
            'address.subdivision_code' => ['nullable', 'string', 'max:6'],
            'address.region' => ['nullable', 'string', 'max:100'],
            'address.postal_code' => ['nullable', 'string', 'max:20'],
            'address.country_code' => ['required', Rule::in(array_column($options['countries'], 'code'))],
            'tax_id' => ['nullable', 'array'],
            'tax_id.type' => ['required_with:tax_id.value', 'nullable', 'string', 'max:20'],
            'tax_id.value' => ['nullable', 'string', 'max:64'], // empty: no tax ID
            'currency' => ['required', Rule::in($options['currencies'])],
            'payment_model' => ['required', Rule::in($options['payment_models'])],
            'billing_email' => ['required', 'email', 'max:255'],
        ], ['address.country_code.in' => 'Choose one of the listed countries.', 'currency.in' => 'Choose one of the listed currencies.', 'payment_model.in' => 'Choose one of the offered payment options.'], [
            'address.line1' => 'address', 'address.line2' => 'address line 2', 'address.city' => 'city', 'address.subdivision_code' => 'state or province',
            'address.region' => 'region', 'address.postal_code' => 'postal code', 'address.country_code' => 'country', 'tax_id.value' => 'tax ID',
            'tax_id.type' => 'tax ID type', 'payment_model' => 'payment option', 'billing_email' => 'billing email',
        ])->validate());
        $address = array_filter(Scalar::map($valid['address']), static fn (mixed $v): bool => $v !== null && $v !== '');
        $taxId = is_array($valid['tax_id'] ?? null) && ($valid['tax_id']['value'] ?? '') !== '' ? ['type' => $valid['tax_id']['type'], 'value' => $valid['tax_id']['value']] : null;

        try {
            $this->billing->setUp($customerId, [
                'customer' => array_filter(['type' => $customer['type'] === 'company' ? 'business' : 'individual', 'legal_name' => $customer['legal_name'] ?? $customer['name'],
                    'display_name' => $customer['name'], 'email' => $user['email'], 'phone' => $customer['phone'], 'country_code' => $customer['country_code'], 'preferred_locale' => $user['locale']],
                    static fn (mixed $v): bool => $v !== null && $v !== ''),
                'address' => $address,
                'tax_id' => $taxId,
                'billing_account' => ['name' => $customer['name'], 'currency' => $valid['currency'], 'payment_model' => $valid['payment_model'], 'billing_email' => $valid['billing_email']],
            ], null);
        } catch (BillingRefused $refused) {
            throw ValidationException::withMessages(self::formErrors($refused));
        } catch (BillingUnavailable) {
            throw new BillingTemporarilyUnavailable;
        }
        $this->audit->recordFor('customer', $customerId, 'onboarding.billing_set_up', ['payment_model' => $valid['payment_model'], 'currency' => $valid['currency']]);
    }

    /** After a postpaid rejection (or before paying): switch the payment option, if the provider offers it. */
    public function changePaymentModel(string $userId, string $model): void
    {
        $customerId = $this->customerOf($userId) ?? throw new StepNotAvailable;
        $readiness = $this->billing->readiness($customerId) ?? throw new StepNotAvailable;
        Validator::make(['payment_model' => $model], ['payment_model' => ['required', Rule::in($this->rules->current()['payment_models'])]])->validate();
        if ($readiness->readyForService || $readiness->paymentModel === $model) {
            throw new StepNotAvailable;
        }
        try {
            $this->billing->changePaymentModel($customerId, $model);
        } catch (BillingUnavailable) {
            throw new BillingTemporarilyUnavailable;
        }
        $this->audit->recordFor('customer', $customerId, 'onboarding.payment_model_changed', ['to' => $model]);
    }

    /**
     * Prepaid: a billing-hosted top-up page. The wallet counts only once billing confirms the payment; the return to
     * the portal proves nothing.
     *
     * @return array{url: string, expires_at: string}
     */
    public function topUp(string $userId, string $amount): array
    {
        $customerId = $this->customerOf($userId) ?? throw new StepNotAvailable;
        $readiness = $this->billing->readiness($customerId);
        if ($readiness === null || $readiness->paymentModel !== 'prepaid' || $readiness->readyForService) {
            throw new StepNotAvailable;
        }
        Validator::make(['amount' => $amount], ['amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,4})?$/D']], ['amount.regex' => 'Enter an amount like 500 or 500.00.'])->validate();
        try {
            return $this->billing->topUpLink($customerId, $amount, $this->urls->to('onboarding', ['payment' => 'returned']));
        } catch (BillingRefused $refused) {
            // Only an amount problem is the payer's to fix; anything else is the provider's setup (e.g. return URL not allowed).
            throw ValidationException::withMessages(['amount' => $refused->fieldErrors['amount'] ?? 'The payment page could not be opened. Please try again later or contact support.']);
        } catch (BillingUnavailable) {
            throw new BillingTemporarilyUnavailable;
        }
    }

    /** International format, as billing requires: + country code and 7–15 digits in all (E.164). */
    public const PHONE_RULE = 'regex:/^\+[1-9][0-9]{6,14}$/D';

    public const PHONE_MESSAGE = 'Include the country code, e.g. +91 98765 43210.';

    /** Phone numbers are typed with spaces, brackets or dashes; they are stored without them (E.164 once valid). */
    public static function phone(mixed $value): ?string
    {
        $phone = is_string($value) ? (string) preg_replace('/[\s().-]/', '', $value) : '';

        return $phone === '' ? null : $phone;
    }

    /** Billing's answer changed (webhook): finish onboarding when that was the last thing missing. */
    public function billingChanged(string $customerId): void
    {
        $customer = $this->customers->profile($customerId);
        if ($customer === null || $customer['status'] !== 'pending' || ! $this->profileComplete($customer) || $this->billing->readiness($customerId)?->readyForService !== true) {
            return;
        }
        $this->complete($customerId);
    }

    /** The pending customer this user is completing (their own sign-up), or null. */
    private function customerOf(string $userId): ?string
    {
        foreach ($this->users->memberships($userId) as $membership) {
            if ($membership['owner'] && ($this->customers->profile($membership['customer_id'])['status'] ?? null) === 'pending') {
                return $membership['customer_id'];
            }
        }

        return null;
    }

    /** @param  array{type: string, name: string, legal_name: string|null, phone: string|null, country_code: string|null}  $customer */
    private function profileComplete(array $customer): bool
    {
        return $customer['country_code'] !== null && ($customer['type'] !== 'company' || filled($customer['legal_name']))
            && (! $this->rules->current()['phone_required'] || filled($customer['phone']));
    }

    private function complete(string $customerId): void
    {
        $this->customers->markOnboarded($customerId);
        $profile = $this->customers->profile($customerId);
        $this->notifier->notify($customerId, 'onboarding', 'Your account is ready', 'Setup is complete. You can now order and manage services.', '/',
            null, 'account.onboarded', ['customer_name' => $profile['name'] ?? '']);
    }

    /** @return array{status: string, reason: string|null} */
    private function paymentStep(?BillingReadiness $readiness): array
    {
        return match (true) {
            $readiness === null => self::step('upcoming'),
            $readiness->readyForService => self::step('complete'),
            $readiness->reason === 'awaiting_top_up' => self::step('action_required', 'Add funds to your wallet to start.'),
            $readiness->reason === 'awaiting_postpaid_approval' => self::step('waiting', 'Your request for monthly billing is being reviewed.'),
            $readiness->reason === 'postpaid_rejected' => self::step('rejected', $readiness->postpaidReason ?? 'Monthly billing was not approved.'),
            default => self::step('waiting', 'Your billing account is being checked.'),
        };
    }

    /** @return array{status: string, reason: string|null} */
    private static function step(string $status, ?string $reason = null): array
    {
        return ['status' => $status, 'reason' => $reason];
    }

    /**
     * The first step that is not complete is the current one, unless it already says what is needed.
     *
     * @param  list<array{key: string, status: string, reason: string|null}>  $steps
     * @return list<array{key: string, status: string, reason: string|null}>
     */
    private static function markCurrent(array $steps): array
    {
        foreach ($steps as $i => $step) {
            if ($step['status'] !== 'complete') {
                $steps[$i]['status'] = $step['status'] === 'upcoming' ? 'current' : $step['status'];
                break;
            }
        }

        return $steps;
    }

    /**
     * Billing's field names match this form (`address.*`, `tax_id.*`); account-level fields map to the form's own.
     *
     * @return array<string, string>
     */
    private static function formErrors(BillingRefused $refused): array
    {
        $map = ['billing_account.currency' => 'currency', 'billing_account.payment_model' => 'payment_model', 'billing_account.billing_email' => 'billing_email', 'billing_account.tax_id_id' => 'tax_id.value'];
        $errors = [];
        foreach ($refused->fieldErrors as $field => $message) {
            // Account-level details (name, phone, country) were entered on the profile step: say so in plain words.
            $errors[$map[$field] ?? (str_starts_with($field, 'customer.') ? 'form' : $field)] = str_starts_with($field, 'customer.')
                ? 'Billing could not accept your '.str_replace('_', ' ', substr($field, 9)).'. Please go back to your details and check it.'
                : $message;
        }

        return $errors === [] ? ['form' => 'Billing could not accept these details. Please check them and try again.'] : $errors;
    }
}
