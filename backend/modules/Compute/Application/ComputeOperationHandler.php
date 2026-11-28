<?php

declare(strict_types=1);

namespace Modules\Compute\Application;

use Modules\Compute\Domain\ComputeAction;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Operations\Contracts\OperationContext;
use Modules\Operations\Contracts\OperationHandler;
use Modules\ProviderConnections\Contracts\Data\OperationHandle;
use Modules\ProviderConnections\Contracts\Data\ResizeSpec;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderNotFound;
use Modules\ProviderConnections\Contracts\ManagesCompute;
use Modules\ProviderConnections\Contracts\ProviderAdapters;
use Modules\Shared\Domain\Scalar;

/** Carries out compute.* operations through the resource's own connection and records what the provider reports. */
final readonly class ComputeOperationHandler implements OperationHandler
{
    public function __construct(private ProviderAdapters $adapters, private ResourceDirectory $resources) {}

    public function submit(OperationContext $operation): OperationHandle
    {
        [$action, $compute, $externalId] = $this->target($operation);

        return match ($action) {
            ComputeAction::Start => $compute->startInstance($externalId),
            ComputeAction::Stop => $compute->stopInstance($externalId, ($operation->request['force'] ?? false) === true),
            ComputeAction::Reboot => $compute->rebootInstance($externalId),
            ComputeAction::Resize => $compute->resizeInstance($externalId, new ResizeSpec(
                (int) Scalar::string($operation->request['cpu_cores'] ?? 0),
                (int) Scalar::string($operation->request['memory_mb'] ?? 0),
                ['compute_offering_external_id' => Scalar::string($operation->request['provider_item_external_id'] ?? null)],
            )),
            ComputeAction::Destroy => $compute->destroyInstance($externalId),
            ComputeAction::Recover => $compute->recoverInstance($externalId),
        };
    }

    public function completed(OperationContext $operation): void
    {
        [, $compute, $externalId] = $this->target($operation);

        try {
            $this->resources->observe((string) $operation->resourceId, $compute->describeInstance($externalId));
        } catch (ProviderNotFound) {
            $this->resources->markDeleted((string) $operation->resourceId); // destroyed and already expunged
        }
    }

    public function verify(OperationContext $operation): ?bool
    {
        [$action, $compute, $externalId] = $this->target($operation);

        try {
            $observed = $this->resources->observe((string) $operation->resourceId, $compute->describeInstance($externalId));
        } catch (ProviderNotFound) {
            return $action === ComputeAction::Destroy ? true : null;
        }

        return $action->happened(
            $observed->state,
            is_int($observed->attributes['cpu_cores'] ?? null) ? $observed->attributes['cpu_cores'] : null,
            is_int($observed->attributes['memory_mb'] ?? null) ? $observed->attributes['memory_mb'] : null,
            is_numeric($operation->request['cpu_cores'] ?? null) ? (int) $operation->request['cpu_cores'] : null,
            is_numeric($operation->request['memory_mb'] ?? null) ? (int) $operation->request['memory_mb'] : null,
        );
    }

    /** @return array{0: ComputeAction, 1: ManagesCompute, 2: string} */
    private function target(OperationContext $operation): array
    {
        $resource = $this->resources->find((string) $operation->resourceId) ?? throw new ProviderNotFound('The machine is no longer in the inventory.');
        $action = ComputeAction::from(substr($operation->type, strlen('compute.')));
        $compute = $this->adapters->withCapability($operation->connectionId, $action->capability(), ManagesCompute::class);

        return [$action, $compute, $resource->externalId];
    }
}
