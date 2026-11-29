<?php

declare(strict_types=1);

namespace Modules\Lifecycle\Contracts;

use Modules\Inventory\Contracts\ResourceSummary;
use Modules\ProviderConnections\Contracts\Data\ResourceState;

/**
 * Service lifecycle transitions (Phase 11). Every transition is validated against the resource's service and
 * management state; the resource only changes state once the provider confirms (never from the request alone).
 */
enum LifecycleTransition: string
{
    /** Bring a discovered or released resource under CMP management (no provider change). */
    case Activate = 'activate';
    /** Stop managing it in the CMP; the infrastructure is left untouched. */
    case Deactivate = 'deactivate';
    /** Restrict it: machines are powered off and locked for the customer. */
    case Suspend = 'suspend';
    /** Lift a suspension; machines that were running are started again. */
    case Restore = 'restore';
    /** Remove it from the provider (machines destroyed — recoverable where supported — volumes deleted, IPs released). */
    case Terminate = 'terminate';

    private const TERMINATE_ACTIONS = [
        'compute.instance' => 'destroy', 'storage.volume' => 'delete', 'storage.snapshot' => 'delete', 'storage.backup' => 'delete',
        'network.network' => 'delete', 'network.vpc' => 'delete', 'network.public_ip' => 'release', 'network.firewall_rule' => 'delete',
        'network.interface' => 'remove',
    ];

    /** Why the transition is not possible now, or null. */
    public function problem(ResourceSummary $resource): ?string
    {
        if ($resource->state === ResourceState::Deleted) {
            return 'The resource no longer exists on the provider.';
        }
        if ($resource->serviceState === 'terminated' && $this !== self::Deactivate) {
            return 'The resource is terminated.';
        }

        return match ($this) {
            self::Activate => in_array($resource->managementState, ['discovered', 'released'], true)
                ? ($resource->customerId === null ? 'Map its provider account to a customer first.' : null)
                : 'The resource is already managed.',
            self::Deactivate => $resource->managementState === 'managed' ? null : 'The resource is not managed.',
            self::Suspend => match (true) {
                in_array($resource->managementState, ['released', 'ignored'], true) => 'The resource is not managed.',
                $resource->serviceState !== 'active' => 'Only active resources can be suspended.',
                default => null,
            },
            self::Restore => $resource->serviceState === 'suspended' ? null : 'Only suspended resources can be restored.',
            self::Terminate => match (true) {
                in_array($resource->managementState, ['released', 'ignored'], true) => 'The resource is not managed.',
                $resource->terminationProtection => 'Delete protection is on for this resource; turn it off first.',
                ! isset(self::TERMINATE_ACTIONS[$resource->type->value]) => 'This kind of resource cannot be terminated here.',
                default => null,
            },
        };
    }

    /**
     * The provider action that carries the transition out, or null when nothing needs to change on the provider.
     *
     * @param  array<string, mixed>  $metadata  what the request remembered (e.g. power state before suspension)
     */
    public function providerAction(ResourceSummary $resource, array $metadata): ?string
    {
        $machine = $resource->type->value === 'compute.instance';

        return match ($this) {
            self::Suspend => $machine && $resource->state === ResourceState::Running ? 'stop' : null,
            self::Restore => $machine && ($metadata['restore_power'] ?? null) === 'running' && $resource->state === ResourceState::Stopped ? 'start' : null,
            self::Terminate => in_array($resource->state, [ResourceState::Destroyed, ResourceState::Deleting], true) ? null : self::TERMINATE_ACTIONS[$resource->type->value] ?? null,
            default => null,
        };
    }

    public function destructive(): bool
    {
        return $this === self::Terminate;
    }

    /** @return array{0: 'service'|'management', 1: string} the state the resource gets once completed */
    public function result(): array
    {
        return match ($this) {
            self::Activate => ['management', 'managed'],
            self::Deactivate => ['management', 'released'],
            self::Suspend => ['service', 'suspended'],
            self::Restore => ['service', 'active'],
            self::Terminate => ['service', 'terminated'],
        };
    }
}
