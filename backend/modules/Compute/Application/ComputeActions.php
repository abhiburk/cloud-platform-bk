<?php

declare(strict_types=1);

namespace Modules\Compute\Application;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\ComputeSizes;
use Modules\Compute\Domain\ComputeAction;
use Modules\Compute\Domain\ComputeActionNotAllowed;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\Operations\Contracts\Operations;
use Modules\Operations\Contracts\OperationSummary;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\ConnectionDirectory;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\ProviderConnections\Contracts\Exceptions\CapabilityNotSupported;

/**
 * Validates and requests a virtual machine action (Phase 8). Authorisation is the caller's job (controllers,
 * Filament); this checks everything about the machine itself before anything is queued.
 */
final readonly class ComputeActions
{
    public function __construct(
        private Operations $operations,
        private ConnectionDirectory $connections,
        private ComputeSizes $sizes,
    ) {}

    /** @param  array{force?: bool, offering_id?: string|null}  $options */
    public function request(ResourceSummary $machine, ComputeAction $action, array $options, ?Authenticatable $actor): OperationSummary
    {
        if ($machine->type !== ResourceType::ComputeInstance || $machine->state === ResourceState::Deleted) {
            throw new ComputeActionNotAllowed('This machine no longer exists.');
        }

        $connection = $this->connections->find($machine->connectionId);
        if ($connection === null || ! $connection->acceptsWork) {
            throw new ComputeActionNotAllowed("The machine's provider connection is not available right now ({$connection?->status}).");
        }
        if (! $this->connections->supports($machine->connectionId, $action->capability())) {
            throw CapabilityNotSupported::for($action->capability(), $connection->name);
        }

        $from = $action->allowedFrom();
        if ($action === ComputeAction::Resize && ($this->connections->constraints($machine->connectionId, Capability::ComputeResize)['requires_stopped'] ?? false) === true) {
            $from = [ResourceState::Stopped];
        }
        if (! in_array($machine->state, $from, true)) {
            throw new ComputeActionNotAllowed("Cannot {$action->value} a machine that is {$machine->state->value}.");
        }

        $request = ['action' => $action->value];
        if ($action === ComputeAction::Stop) {
            $request['force'] = ($options['force'] ?? false) === true;
        }
        if ($action === ComputeAction::Resize) {
            $size = isset($options['offering_id']) ? $this->sizes->find($options['offering_id'], $machine->connectionId, $machine->zoneItemId) : null;
            if ($size === null) {
                throw ValidationException::withMessages(['offering_id' => 'Choose a compute size available where this machine runs.']);
            }
            $request += ['offering_id' => $size->offeringId, 'cpu_cores' => $size->cpuCores, 'memory_mb' => $size->memoryMb, 'provider_item_external_id' => $size->providerItemExternalId];
        }

        return $this->operations->request($action->operationType(), $machine->connectionId, $machine->id, $request, $actor);
    }
}
