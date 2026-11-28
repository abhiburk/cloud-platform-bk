<?php

declare(strict_types=1);

namespace Modules\Catalog\Application;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Domain\Models\Location;
use Modules\Catalog\Domain\Models\OfferingAvailability;
use Modules\Catalog\Domain\Models\TechnicalOffering;
use Modules\Catalog\Domain\OfferingCategory;
use Modules\Inventory\Contracts\InventoryLookup;
use Modules\ProviderConnections\Contracts\ConnectionDirectory;
use Modules\ProviderConnections\Contracts\Data\InventoryKind;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;

/**
 * Technical catalog management (Phase 7): locations, offerings, availability per location. Technical facts only —
 * prices, subscriptions and invoices are CloudBill's; offerings carry CloudBill codes for Phase 14.
 */
final readonly class Catalog
{
    /** CloudBill's code format (catalog services / offerings). */
    private const CODE = '/^[a-z0-9][a-z0-9._-]{0,99}$/';

    public function __construct(
        private OfferingValidator $validator,
        private ConnectionDirectory $connections,
        private InventoryLookup $inventory,
        private Audit $audit,
    ) {}

    public function createLocation(string $connectionId, string $zoneItemId, string $code, string $name, ?string $description = null): Location
    {
        Validator::make(compact('code', 'name'), [
            'code' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9][a-z0-9-]*$/'],
            'name' => ['required', 'string', 'max:255'],
        ])->validate();

        if ($this->connections->find($connectionId) === null) {
            throw ValidationException::withMessages(['connection_id' => 'Unknown connection.']);
        }
        $zone = $this->inventory->find($zoneItemId);
        if ($zone === null || $zone->connectionId !== $connectionId || $zone->kind !== InventoryKind::Zone || $zone->removed) {
            throw ValidationException::withMessages(['zone_item_id' => 'Choose a discovered zone of this connection.']);
        }

        return DB::transaction(function () use ($connectionId, $zoneItemId, $code, $name, $description): Location {
            if (Location::query()->whereRaw('lower(code) = ?', [strtolower($code)])->exists()) {
                throw ValidationException::withMessages(['code' => 'Another location already uses this code.']);
            }
            if (Location::query()->where('zone_item_id', $zoneItemId)->exists()) {
                throw ValidationException::withMessages(['zone_item_id' => 'This zone already backs another location.']);
            }

            $location = new Location(['code' => $code, 'name' => $name, 'description' => $description]);
            $location->forceFill(['connection_id' => $connectionId, 'zone_item_id' => $zoneItemId])->save();
            $this->audit->record('catalog.location_created', $location, ['code' => $code, 'name' => $name, 'connection_id' => $connectionId]);

            return $location;
        });
    }

    public function setLocationStatus(Location $location, string $status): void
    {
        if (! in_array($status, ['active', 'inactive'], true)) {
            throw ValidationException::withMessages(['status' => 'Unknown status.']);
        }

        DB::transaction(function () use ($location, $status): void {
            $location->forceFill(['status' => $status])->save();
            $this->audit->record('catalog.location_status_changed', $location, ['status' => $status]);
        });
        $this->revalidate(OfferingAvailability::query()->where('location_id', $location->id)->get());
    }

    /** @param  array<string, mixed>  $data */
    public function createOffering(array $data): TechnicalOffering
    {
        $valid = $this->validateOffering($data);

        return DB::transaction(function () use ($valid): TechnicalOffering {
            $offering = TechnicalOffering::query()->create($valid);
            $this->audit->record('catalog.offering_created', $offering, $valid);

            return $offering;
        });
    }

    /** @param  array<string, mixed>  $data  category cannot change */
    public function updateOffering(TechnicalOffering $offering, array $data): void
    {
        $valid = $this->validateOffering([...$data, 'category' => $offering->category->value], $offering);

        DB::transaction(function () use ($offering, $valid): void {
            $offering->fill($valid);
            $changes = $offering->getDirty();
            $offering->save();
            if ($changes !== []) {
                $this->audit->record('catalog.offering_updated', $offering, $changes);
            }
        });
        $this->revalidate($offering->availabilities()->get());
    }

    /** Offers the offering at a location through a provider item of the location's connection, and validates it. */
    public function makeAvailable(TechnicalOffering $offering, Location $location, ?string $providerItemId): OfferingAvailability
    {
        if ($offering->status === 'retired') {
            throw ValidationException::withMessages(['offering' => 'A retired offering cannot be made available.']);
        }

        $availability = DB::transaction(function () use ($offering, $location, $providerItemId): OfferingAvailability {
            if ($providerItemId !== null) {
                $item = $this->inventory->find($providerItemId);
                if ($item === null || $item->connectionId !== $location->connection_id) {
                    throw ValidationException::withMessages(['provider_item_id' => 'Choose a provider item of the location\'s connection.']);
                }
            }
            $availability = OfferingAvailability::query()->updateOrCreate(
                ['offering_id' => $offering->id, 'location_id' => $location->id],
                ['connection_id' => $location->connection_id, 'provider_item_id' => $providerItemId, 'validation_status' => 'pending', 'validation_errors' => []],
            );
            $this->audit->record('catalog.availability_set', $offering, ['location' => $location->code, 'provider_item_id' => $providerItemId]);

            return $availability;
        });

        $this->revalidate([$availability]);

        return $availability->refresh();
    }

    public function removeAvailability(OfferingAvailability $availability): void
    {
        DB::transaction(function () use ($availability): void {
            $availability->delete();
            $this->audit->recordFor('technical_offering', $availability->offering_id, 'catalog.availability_removed', ['location_id' => $availability->location_id]);
        });
    }

    /** Draft → published: needs at least one valid availability. */
    public function publish(TechnicalOffering $offering): void
    {
        $this->revalidate($offering->availabilities()->get());

        if (! $offering->availabilities()->where('validation_status', 'valid')->exists()) {
            throw ValidationException::withMessages(['offering' => 'Publish needs at least one location where the offering is valid.']);
        }

        DB::transaction(function () use ($offering): void {
            $offering->forceFill(['status' => 'published', 'published_at' => $offering->published_at ?? Date::now()])->save();
            $this->audit->record('catalog.offering_published', $offering);
        });
    }

    /** No longer orderable; existing resources are unaffected. */
    public function retire(TechnicalOffering $offering): void
    {
        DB::transaction(function () use ($offering): void {
            $offering->forceFill(['status' => 'retired'])->save();
            $this->audit->record('catalog.offering_retired', $offering);
        });
    }

    /**
     * Re-checks availabilities (after changes or an inventory synchronisation).
     *
     * @param  iterable<OfferingAvailability>  $availabilities
     */
    public function revalidate(iterable $availabilities): void
    {
        foreach ($availabilities as $availability) {
            $offering = TechnicalOffering::query()->find($availability->offering_id);
            $location = Location::query()->find($availability->location_id);
            if ($offering === null || $location === null) {
                continue;
            }

            $errors = $this->validator->validate($offering, $location, $availability->provider_item_id);
            $availability->forceFill([
                'validation_status' => $errors === [] ? 'valid' : 'invalid',
                'validation_errors' => $errors,
                'validated_at' => Date::now(),
            ])->save();
        }
    }

    public function revalidateConnection(string $connectionId): void
    {
        $this->revalidate(OfferingAvailability::query()->where('connection_id', $connectionId)->get());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validateOffering(array $data, ?TechnicalOffering $offering = null): array
    {
        $category = OfferingCategory::tryFrom(Scalar::string($data['category'] ?? null));
        $needs = static fn (string $field, array $categories): array => $category !== null && in_array($category, $categories, true)
            ? ['required', 'integer']
            : ['nullable', 'prohibited'];

        $valid = Validator::make($data, [
            'code' => ['required', 'string', 'regex:'.self::CODE, function (string $attribute, mixed $value, \Closure $fail) use ($offering): void {
                if (is_string($value) && TechnicalOffering::query()->whereRaw('lower(code) = ?', [strtolower($value)])
                    ->when($offering !== null, static fn ($q) => $q->whereKeyNot($offering?->id))->exists()) {
                    $fail('Another offering already uses this code.');
                }
            }],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'category' => ['required', Rule::enum(OfferingCategory::class)],
            'cpu_cores' => [...$needs('cpu_cores', [OfferingCategory::Compute]), 'min:1', 'max:512'],
            'memory_mb' => [...$needs('memory_mb', [OfferingCategory::Compute]), 'min:128', 'max:4194304'],
            'root_disk_gb' => [$category === OfferingCategory::Compute ? 'nullable' : 'prohibited', 'integer', 'min:1', 'max:65536'],
            'volume_size_gb' => [...$needs('volume_size_gb', [OfferingCategory::Storage]), 'min:1', 'max:65536'],
            'billing_service_code' => ['nullable', 'string', 'regex:'.self::CODE],
            'billing_offering_code' => ['nullable', 'string', 'regex:'.self::CODE],
            // Billing workflow override (ADR-0024); null = the tenant's default.
            'billing_policy' => ['nullable', Rule::in(['none', 'register', 'preauthorize', 'existing_subscription'])],
            'preauthorization_mode' => ['nullable', Rule::in(['price_check', 'credit_check'])],
        ])->validate();

        return Scalar::map($valid);
    }
}
