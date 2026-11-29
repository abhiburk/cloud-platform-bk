<?php

declare(strict_types=1);

namespace Modules\Customers\Application;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Customers\Domain\Models\Customer;
use Modules\Customers\Domain\Models\CustomerContact;
use Modules\Customers\Domain\Models\Reseller;
use Modules\Licensing\Contracts\Entitlements;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;

/**
 * Operational customer management for the current tenant (Phase 6). Every change is audited on the customer, which
 * is its operational history. No billing data: profiles here are for operations and contact only.
 */
final readonly class Customers
{
    public function __construct(private Audit $audit, private Entitlements $entitlements) {}

    /** @param  array<string, mixed>  $profile */
    public function create(array $profile, ?string $resellerId = null): Customer
    {
        $valid = $this->validateProfile($profile);

        return DB::transaction(function () use ($valid, $resellerId): Customer {
            $this->entitlements->ensureWithinLimit('customers', Customer::query()->where('status', '!=', Customer::STATUS_CLOSED)->count());

            $customer = new Customer($valid);
            $customer->reseller_id = $this->resellerOrNull($resellerId);
            $customer->onboarded_at = Date::now(); // set up by staff: nothing left to onboard
            $customer->save();
            $this->audit->record('customer.created', $customer, [...$valid, 'reseller_id' => $customer->reseller_id]);

            return $customer;
        });
    }

    /** @param  array<string, mixed>  $profile */
    public function update(Customer $customer, array $profile): void
    {
        $valid = $this->validateProfile($profile, $customer);

        DB::transaction(function () use ($customer, $valid): void {
            $customer->fill($valid);
            $changes = $customer->getDirty();
            $customer->save();
            if ($changes !== []) {
                $this->audit->record('customer.updated', $customer, $changes);
            }
        });
    }

    /** active ⇄ suspended; → closed is final (access ends, history is kept). */
    public function setStatus(Customer $customer, string $status, ?string $reason = null): void
    {
        if (! in_array($status, [Customer::STATUS_ACTIVE, Customer::STATUS_SUSPENDED, Customer::STATUS_CLOSED], true)) {
            throw ValidationException::withMessages(['status' => 'Unknown status.']);
        }
        if ($customer->status === Customer::STATUS_CLOSED && $status !== Customer::STATUS_CLOSED) {
            throw ValidationException::withMessages(['status' => 'A closed customer cannot be reopened.']);
        }
        if ($status !== Customer::STATUS_ACTIVE && trim((string) $reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required to suspend or close a customer.']);
        }
        if ($status === $customer->status) {
            return;
        }

        DB::transaction(function () use ($customer, $status, $reason): void {
            $from = $customer->status;
            $customer->forceFill(['status' => $status, 'closed_at' => $status === Customer::STATUS_CLOSED ? Date::now() : null])->save();
            if ($from === Customer::STATUS_PENDING && $status === Customer::STATUS_ACTIVE) {
                $customer->forceFill(['onboarded_at' => Date::now()])->save(); // activating a pending customer completes its onboarding
            }
            $this->audit->record('customer.status_changed', $customer, ['from' => $from, 'to' => $status, 'reason' => $reason]);
        });
    }

    /** Moves a customer to a reseller, or makes it a direct customer (null). */
    public function assignReseller(Customer $customer, ?string $resellerId): void
    {
        $resellerId = $this->resellerOrNull($resellerId);
        if ($resellerId === $customer->reseller_id) {
            return;
        }

        DB::transaction(function () use ($customer, $resellerId): void {
            $from = $customer->reseller_id;
            $customer->forceFill(['reseller_id' => $resellerId])->save();
            $this->audit->record('customer.reseller_changed', $customer, ['from' => $from, 'to' => $resellerId]);
        });
    }

    /** @param  array<string, mixed>  $data */
    public function addContact(Customer $customer, array $data): CustomerContact
    {
        $valid = $this->validateContact($data);

        return DB::transaction(function () use ($customer, $valid): CustomerContact {
            if ($valid['is_primary'] ?? false) {
                $customer->contacts()->update(['is_primary' => false]);
            }
            /** @var CustomerContact $contact */
            $contact = $customer->contacts()->create($valid);
            $this->audit->record('customer.contact_added', $customer, ['contact_id' => $contact->id, 'name' => $contact->name, 'role' => $contact->role]);

            return $contact;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function updateContact(CustomerContact $contact, array $data): void
    {
        $valid = $this->validateContact($data);

        DB::transaction(function () use ($contact, $valid): void {
            if (($valid['is_primary'] ?? false) && ! $contact->is_primary) {
                CustomerContact::query()->where('customer_id', $contact->customer_id)->update(['is_primary' => false]);
            }
            $contact->fill($valid)->save();
            $this->audit->recordFor('customer', $contact->customer_id, 'customer.contact_updated', ['contact_id' => $contact->id, 'name' => $contact->name]);
        });
    }

    public function removeContact(CustomerContact $contact): void
    {
        DB::transaction(function () use ($contact): void {
            $contact->delete();
            $this->audit->recordFor('customer', $contact->customer_id, 'customer.contact_removed', ['contact_id' => $contact->id, 'name' => $contact->name]);
        });
    }

    private function resellerOrNull(?string $resellerId): ?string
    {
        if ($resellerId === null || $resellerId === '') {
            return null;
        }
        if (! Reseller::query()->whereKey($resellerId)->exists()) {
            throw ValidationException::withMessages(['reseller_id' => 'Unknown reseller.']);
        }

        return $resellerId;
    }

    /**
     * @param  array<string, mixed>  $profile
     * @return array<string, mixed>
     */
    private function validateProfile(array $profile, ?Customer $customer = null): array
    {
        return Scalar::map(Validator::make($profile, [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['sometimes', Rule::in(['company', 'individual'])],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:50', function (string $attribute, mixed $value, \Closure $fail) use ($customer): void {
                if (is_string($value) && $value !== '' && Customer::query()->whereRaw('lower(reference) = lower(?)', [$value])
                    ->when($customer !== null, static fn ($q) => $q->whereKeyNot($customer?->id))->exists()) {
                    $fail('Another customer already uses this reference.');
                }
            }],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'country_code' => ['nullable', 'string', 'size:2', 'alpha'],
            'website' => ['nullable', 'url', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ])->validate());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validateContact(array $data): array
    {
        return Scalar::map(Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:255'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:50'],
            'role' => ['required', Rule::in(CustomerContact::ROLES)],
            'is_primary' => ['sometimes', 'boolean'],
        ])->validate());
    }
}
