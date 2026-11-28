<?php

declare(strict_types=1);

namespace Modules\Compute\Application;

use Modules\Compute\Domain\ComputeAction;
use Modules\Operations\Contracts\OperationContext;
use Modules\Operations\Contracts\ResourceOperationHandler;
use Modules\ProviderConnections\Contracts\Data\OperationHandle;
use Modules\ProviderConnections\Contracts\Data\ResizeSpec;
use Modules\ProviderConnections\Contracts\ManagesCompute;
use Modules\Shared\Domain\Scalar;

/** Sends compute.* operations through the machine's own connection. */
final class ComputeOperationHandler extends ResourceOperationHandler
{
    public function submit(OperationContext $operation): OperationHandle
    {
        $machine = $this->target($operation);
        $action = ComputeAction::from(substr($operation->type, strlen('compute.')));
        $compute = $this->adapters->withCapability($operation->connectionId, $action->capability(), ManagesCompute::class);
        $id = $machine->externalId;

        return match ($action) {
            ComputeAction::Start => $compute->startInstance($id),
            ComputeAction::Stop => $compute->stopInstance($id, ($operation->request['force'] ?? false) === true),
            ComputeAction::Reboot => $compute->rebootInstance($id),
            ComputeAction::Resize => $compute->resizeInstance($id, new ResizeSpec(
                self::int($operation->request['cpu_cores'] ?? null) ?? 0,
                self::int($operation->request['memory_mb'] ?? null) ?? 0,
                ['compute_offering_external_id' => Scalar::string($operation->request['provider_item_external_id'] ?? null)],
            )),
            ComputeAction::Destroy => $compute->destroyInstance($id),
            ComputeAction::Recover => $compute->recoverInstance($id),
        };
    }

    public function verify(OperationContext $operation): ?bool
    {
        if ($operation->type !== ComputeAction::Resize->operationType()) {
            return parent::verify($operation);
        }

        $machine = $this->target($operation);
        $observed = $this->resources->observe($machine->id, $this->discovery($operation)->describeResource($machine->type, $machine->externalId));

        return self::int($observed->attributes['cpu_cores'] ?? null) === self::int($operation->request['cpu_cores'] ?? null)
            && self::int($observed->attributes['memory_mb'] ?? null) === self::int($operation->request['memory_mb'] ?? null) ? true : null;
    }

    private static function int(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
