<?php

declare(strict_types=1);

namespace Modules\Compute\Application;

use Modules\Compute\Domain\ComputeAction;
use Modules\Operations\Contracts\OperationContext;
use Modules\Operations\Contracts\ResourceOperationHandler;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\InstanceSpec;
use Modules\ProviderConnections\Contracts\Data\OperationHandle;
use Modules\ProviderConnections\Contracts\Data\ResizeSpec;
use Modules\ProviderConnections\Contracts\ManagesCompute;
use Modules\ProviderConnections\Contracts\ProvisionsInstances;
use Modules\Shared\Domain\Scalar;

/** Sends compute.* operations through the machine's own connection. */
final class ComputeOperationHandler extends ResourceOperationHandler
{
    public function submit(OperationContext $operation): OperationHandle
    {
        if ($operation->type === 'compute.instance.create') {
            return $this->create($operation);
        }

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

    public function verify(OperationContext $operation): bool|string|null
    {
        if ($operation->type !== ComputeAction::Resize->operationType()) {
            return parent::verify($operation);
        }

        $machine = $this->target($operation);
        $observed = $this->resources->observe($machine->id, $this->discovery($operation)->describeResource($machine->type, $machine->externalId));

        return self::int($observed->attributes['cpu_cores'] ?? null) === self::int($operation->request['cpu_cores'] ?? null)
            && self::int($observed->attributes['memory_mb'] ?? null) === self::int($operation->request['memory_mb'] ?? null) ? true : null;
    }

    private function create(OperationContext $operation): OperationHandle
    {
        $r = $operation->request;

        return $this->adapters->withCapability($operation->connectionId, Capability::ComputeProvision, ProvisionsInstances::class)->createInstance(new InstanceSpec(
            Scalar::string($r['zone_external_id'] ?? null),
            Scalar::string($r['name'] ?? null),
            Scalar::string($r['template_external_id'] ?? null),
            self::int($r['cpu_cores'] ?? null) ?? 0,
            self::int($r['memory_mb'] ?? null) ?? 0,
            self::int($r['root_disk_gb'] ?? null),
            Scalar::strings(is_array($r['network_external_ids'] ?? null) ? $r['network_external_ids'] : []),
            Scalar::nullableString($r['account_external_id'] ?? null),
            [
                'hostname' => Scalar::string($r['hostname'] ?? null),
                'service_offering_id' => Scalar::string($r['service_offering_id'] ?? null),
                'account_name' => Scalar::nullableString($r['account_name'] ?? null),
                'domain_id' => Scalar::nullableString($r['domain_id'] ?? null),
            ],
        ));
    }

    private static function int(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
