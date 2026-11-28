<?php

declare(strict_types=1);

namespace Modules\Compute\Domain;

use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\OfferingChoices;
use Modules\Compute\Application\ComputeOperationHandler;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\Operations\Contracts\ResourceAction;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

/** Virtual machine actions (Phase 8), run as tracked operations through the generic resource actions. */
enum ComputeAction: string implements ResourceAction
{
    case Start = 'start';
    case Stop = 'stop';
    case Reboot = 'reboot';
    case Resize = 'resize';
    case Destroy = 'destroy';
    case Recover = 'recover';

    public function name(): string
    {
        return $this->value;
    }

    public function resourceType(): ResourceType
    {
        return ResourceType::ComputeInstance;
    }

    public function operationType(): string
    {
        return 'compute.'.$this->value;
    }

    public function capability(): Capability
    {
        return match ($this) {
            self::Resize => Capability::ComputeResize,
            self::Recover => Capability::ComputeRecover,
            default => Capability::ComputeInstances,
        };
    }

    public function allowedFrom(array $constraints): array
    {
        return match ($this) {
            self::Start => [ResourceState::Stopped],
            self::Stop, self::Reboot => [ResourceState::Running],
            self::Resize => ($constraints['requires_stopped'] ?? false) === true ? [ResourceState::Stopped] : [ResourceState::Running, ResourceState::Stopped],
            self::Destroy => [ResourceState::Running, ResourceState::Stopped, ResourceState::Error],
            self::Recover => [ResourceState::Destroyed],
        };
    }

    public function unavailableReason(ResourceSummary $resource): ?string
    {
        return null;
    }

    public function portalPermission(): string
    {
        return in_array($this, [self::Start, self::Stop, self::Reboot], true) ? 'compute.operate' : 'compute.manage';
    }

    public function staffPermission(): string
    {
        return 'compute.manage';
    }

    public function prepare(ResourceSummary $resource, array $input): array
    {
        return match ($this) {
            self::Stop => ['force' => ($input['force'] ?? false) === true],
            self::Resize => self::resizeTo($resource, is_string($input['offering_id'] ?? null) ? $input['offering_id'] : null),
            default => [],
        };
    }

    public function expectedAfter(): array
    {
        return match ($this) {
            self::Start, self::Reboot => [ResourceState::Running],
            self::Stop, self::Recover => [ResourceState::Stopped],
            self::Resize => [], // verified by size in the handler
            self::Destroy => [ResourceState::Destroyed, ResourceState::Deleting, ResourceState::Deleted],
        };
    }

    public function handler(): string
    {
        return ComputeOperationHandler::class;
    }

    /** @return array<string, mixed> */
    private static function resizeTo(ResourceSummary $machine, ?string $offeringId): array
    {
        $size = $offeringId === null ? null : app(OfferingChoices::class)->find('compute', $offeringId, $machine->connectionId, $machine->zoneItemId);
        if ($size === null || $size->providerItemExternalId === null) {
            throw ValidationException::withMessages(['offering_id' => 'Choose a compute size available where this machine runs.']);
        }

        return ['offering_id' => $size->offeringId, 'cpu_cores' => $size->cpuCores, 'memory_mb' => $size->memoryMb, 'provider_item_external_id' => $size->providerItemExternalId];
    }
}
