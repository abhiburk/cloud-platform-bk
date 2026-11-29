<?php

declare(strict_types=1);

namespace Modules\Customers\Application;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\Customers\Contracts\CustomerOnboarding;
use Modules\Customers\Domain\Models\Customer;
use Modules\Licensing\Contracts\Entitlements;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;

/** Self-service customers during onboarding (ADR-0039). Staff-created customers never pass through here. */
final readonly class PendingCustomers implements CustomerOnboarding
{
    public function __construct(private Audit $audit, private Entitlements $entitlements) {}

    public function createPending(string $type, string $name, ?string $email): string
    {
        $valid = Scalar::map(Validator::make(['type' => $type, 'name' => $name, 'email' => $email], [
            'type' => ['required', Rule::in(['company', 'individual'])],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
        ])->validate());

        return DB::transaction(function () use ($valid): string {
            $this->entitlements->ensureWithinLimit('customers', Customer::query()->where('status', '!=', Customer::STATUS_CLOSED)->count());
            $customer = new Customer($valid);
            $customer->status = Customer::STATUS_PENDING;
            $customer->save();
            $this->audit->record('customer.signed_up', $customer, $valid);

            return $customer->id;
        });
    }

    public function profile(string $customerId): ?array
    {
        $customer = Customer::query()->find($customerId);

        return $customer === null ? null : [
            'id' => $customer->id, 'type' => $customer->type, 'name' => $customer->name, 'legal_name' => $customer->legal_name, 'phone' => $customer->phone,
            'country_code' => $customer->country_code, 'status' => $customer->status, 'onboarded_at' => $customer->onboarded_at?->toIso8601ZuluString(),
        ];
    }

    public function updateProfile(string $customerId, array $profile): void
    {
        $customer = Customer::query()->findOrFail($customerId);
        $valid = Scalar::map(Validator::make($profile, [
            'type' => ['sometimes', Rule::in(['company', 'individual'])],
            'name' => ['sometimes', 'string', 'max:255'],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'country_code' => ['sometimes', 'nullable', 'string', 'size:2', 'alpha'],
        ])->validate());
        if (isset($valid['country_code']) && is_string($valid['country_code'])) {
            $valid['country_code'] = strtoupper($valid['country_code']);
        }

        DB::transaction(function () use ($customer, $valid): void {
            $customer->fill($valid)->save();
            $this->audit->record('customer.profile_completed', $customer, $valid);
        });
    }

    public function markOnboarded(string $customerId, ?Authenticatable $actor = null): void
    {
        DB::transaction(function () use ($customerId, $actor): void {
            $customer = Customer::query()->whereKey($customerId)->lockForUpdate()->firstOrFail();
            if ($customer->status !== Customer::STATUS_PENDING) {
                return;
            }
            $customer->forceFill(['status' => Customer::STATUS_ACTIVE, 'onboarded_at' => Date::now()])->save();
            $this->audit->record('customer.onboarded', $customer, ['by' => $actor === null ? 'journey' : 'staff'], $actor);
        });
    }
}
