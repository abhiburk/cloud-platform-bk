<?php

declare(strict_types=1);

namespace Modules\Compute\Application;

use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\Images;
use Modules\Operations\Contracts\Provisioning\OwnedResources;
use Modules\Operations\Contracts\Provisioning\Provisioner;
use Modules\Operations\Contracts\Provisioning\ProvisioningPlan;
use Modules\Operations\Contracts\Provisioning\ProvisioningRequest;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

/**
 * Virtual machines from compute offerings (Phase 10). Parameters: `image_id` (catalog image at the location), optional
 * `network_id` (one of the customer's networks there). The hostname carries the order reference, so an unknown
 * outcome is matched to exactly this machine.
 */
final readonly class ComputeProvisioner implements Provisioner
{
    public function __construct(private Images $images) {}

    public function category(): string
    {
        return 'compute';
    }

    public function resourceType(): ResourceType
    {
        return ResourceType::ComputeInstance;
    }

    public function capability(): Capability
    {
        return Capability::ComputeProvision;
    }

    public function plan(ProvisioningRequest $request): ProvisioningPlan
    {
        $image = is_string($request->parameters['image_id'] ?? null)
            ? $this->images->find($request->parameters['image_id'], $request->connectionId, $request->zoneItemId) : null;
        if ($image === null) {
            throw ValidationException::withMessages(['parameters.image_id' => 'Choose an image available at this location.']);
        }
        if ($request->providerItemExternalId === null || $request->cpuCores === null || $request->memoryMb === null) {
            throw ValidationException::withMessages(['offering_id' => 'The offering cannot be provisioned at this location.']);
        }
        $network = isset($request->parameters['network_id'])
            ? OwnedResources::require($request, $request->parameters['network_id'], [ResourceType::Network], 'parameters.network_id') : null;
        $hostname = 'cp-'.substr(str_replace('-', '', $request->reference), 0, 12);

        return new ProvisioningPlan('compute.instance.create', ComputeOperationHandler::class, [
            ...OwnedResources::base($request, ResourceType::ComputeInstance->value, ['hostname' => $hostname]),
            'name' => $request->name,
            'hostname' => $hostname,
            'image_id' => $image->id,
            'template_external_id' => $image->templateExternalId,
            'service_offering_id' => $request->providerItemExternalId,
            'cpu_cores' => $request->cpuCores,
            'memory_mb' => $request->memoryMb,
            'root_disk_gb' => $request->rootDiskGb,
            'network_external_ids' => $network === null ? [] : [$network->externalId],
        ]);
    }
}
