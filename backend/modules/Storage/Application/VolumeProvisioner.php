<?php

declare(strict_types=1);

namespace Modules\Storage\Application;

use Illuminate\Validation\ValidationException;
use Modules\Operations\Contracts\Provisioning\OwnedResources;
use Modules\Operations\Contracts\Provisioning\Provisioner;
use Modules\Operations\Contracts\Provisioning\ProvisioningPlan;
use Modules\Operations\Contracts\Provisioning\ProvisioningRequest;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

/** Volumes from storage offerings (Phase 10). Custom-size disk offerings take `size_gb`, others use the offering's size. */
final class VolumeProvisioner implements Provisioner
{
    public function category(): string
    {
        return 'storage';
    }

    public function resourceType(): ResourceType
    {
        return ResourceType::StorageVolume;
    }

    public function capability(): Capability
    {
        return Capability::StorageVolumes;
    }

    public function plan(ProvisioningRequest $request): ProvisioningPlan
    {
        if ($request->providerItemExternalId === null) {
            throw ValidationException::withMessages(['offering_id' => 'The offering has no disk offering at this location.']);
        }
        $custom = ($request->providerItemAttributes['customizable'] ?? false) === true;
        $requested = $request->parameters['size_gb'] ?? null;
        $size = $custom && is_numeric($requested) ? (int) $requested : $request->sizeGb;
        if ($size === null || $size < 1 || $size > 65536) {
            throw ValidationException::withMessages(['parameters.size_gb' => 'Enter a size between 1 and 65536 GB.']);
        }

        return new ProvisioningPlan('storage.volume.create', StorageOperationHandler::class, [
            ...OwnedResources::base($request, ResourceType::StorageVolume->value, ['name' => $request->name]),
            'name' => $request->name,
            'size_gb' => $size,
            'custom_size' => $custom,
            'disk_offering_id' => $request->providerItemExternalId,
        ]);
    }
}
