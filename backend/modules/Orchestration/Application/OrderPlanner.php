<?php

declare(strict_types=1);

namespace Modules\Orchestration\Application;

use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\LocationRef;
use Modules\Catalog\Contracts\Locations;
use Modules\Catalog\Contracts\OfferingChoice;
use Modules\Catalog\Contracts\OfferingChoices;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Inventory\Contracts\InventoryLookup;
use Modules\Inventory\Contracts\ProviderAccountDirectory;
use Modules\Operations\Contracts\ActionNotAllowed;
use Modules\Operations\Contracts\Provisioning\Provisioner;
use Modules\Operations\Contracts\Provisioning\Provisioners;
use Modules\Operations\Contracts\Provisioning\ProvisioningPlan;
use Modules\Operations\Contracts\Provisioning\ProvisioningRequest;
use Modules\Orchestration\Domain\Models\Order;
use Modules\ProviderConnections\Contracts\ConnectionDirectory;
use Modules\ProviderConnections\Contracts\Exceptions\CapabilityNotSupported;

/**
 * Every check an order passes, run when it is placed and again right before provisioning (things change while an
 * order waits): customer eligible, location active, offering published and valid there, connection selected by the
 * location and able to provision it, zone usable, customer's provider account mapped, parameters valid.
 */
final readonly class OrderPlanner
{
    public function __construct(
        private CustomerDirectory $customers,
        private Locations $locations,
        private OfferingChoices $offerings,
        private Provisioners $provisioners,
        private ConnectionDirectory $connections,
        private InventoryLookup $inventory,
        private ProviderAccountDirectory $accounts,
    ) {}

    /**
     * @param  array<string, mixed>  $parameters
     * @return array{location: LocationRef, offering: OfferingChoice, provisioner: Provisioner, plan: ProvisioningPlan}
     *
     * @throws ValidationException
     * @throws ActionNotAllowed
     * @throws CapabilityNotSupported
     */
    public function plan(string $reference, string $customerId, string $offeringId, string $locationId, string $name, array $parameters): array
    {
        $owner = $this->customers->ownership($customerId);
        if ($owner === null || $owner->customerStatus !== 'active' || ($owner->resellerId !== null && $owner->resellerStatus !== 'active')) {
            throw new ActionNotAllowed('The customer account cannot order right now (suspended or closed).');
        }

        $location = $this->locations->find($locationId);
        if ($location === null || ! $location->active) {
            throw ValidationException::withMessages(['location_id' => 'Choose an available location.']);
        }

        $offering = $this->offerings->find(null, $offeringId, $location->connectionId, $location->zoneItemId)
            ?? throw ValidationException::withMessages(['offering_id' => 'This offering cannot be ordered at this location.']);
        $provisioner = $this->provisioners->for($offering->category)
            ?? throw ValidationException::withMessages(['offering_id' => 'This kind of offering cannot be ordered yet.']);
        $quota = app(CustomerQuotas::class)->refusal($customerId, $offering->category);
        if ($quota !== null && ! $this->replanning($reference)) {
            throw new ActionNotAllowed($quota);
        }

        $connection = $this->connections->find($location->connectionId);
        if ($connection === null || ! $connection->acceptsWork) {
            throw new ActionNotAllowed('This location is temporarily unavailable.');
        }
        if (! $this->connections->supports($location->connectionId, $provisioner->capability())) {
            throw CapabilityNotSupported::for($provisioner->capability(), $location->name);
        }

        $zone = $this->inventory->find($location->zoneItemId);
        if ($zone === null || ! $zone->usable()) {
            throw new ActionNotAllowed('This location is temporarily unavailable.');
        }

        $account = $this->accounts->forCustomer($customerId, $location->connectionId)
            ?? throw new ActionNotAllowed('Your account is not set up at this location yet; please contact your provider.');

        $plan = $provisioner->plan(new ProvisioningRequest(
            $reference, $customerId, $location->connectionId, $location->zoneItemId, $zone->externalId, $name, $account,
            $offering->offeringId, $offering->cpuCores, $offering->memoryMb, $offering->rootDiskGb, $offering->sizeGb,
            $offering->providerItemExternalId, $offering->providerItemAttributes, $parameters,
        ));

        return ['location' => $location, 'offering' => $offering, 'provisioner' => $provisioner, 'plan' => $plan];
    }

    /** An order already counted in the quota is checked again before provisioning; it must not refuse itself. */
    private function replanning(string $reference): bool
    {
        return Order::query()->whereKey($reference)->exists();
    }
}
