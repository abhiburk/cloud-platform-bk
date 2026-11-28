<?php

declare(strict_types=1);

namespace Modules\Operations\Contracts\Provisioning;

use Illuminate\Validation\ValidationException;
use Modules\Operations\Contracts\ActionNotAllowed;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

/** Creates resources of one catalog category (compute, storage, network, vpc, public_ip). Registered by its module. */
interface Provisioner
{
    public function category(): string;

    public function resourceType(): ResourceType;

    public function capability(): Capability;

    /**
     * Validates the order's parameters (images, networks and other resources it refers to must be the customer's,
     * on the same connection and zone) and plans the create operation. Called when the order is placed and again
     * right before provisioning.
     *
     * @throws ValidationException
     * @throws ActionNotAllowed
     */
    public function plan(ProvisioningRequest $request): ProvisioningPlan;
}
