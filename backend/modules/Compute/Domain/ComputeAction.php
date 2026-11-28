<?php

declare(strict_types=1);

namespace Modules\Compute\Domain;

use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\ResourceState;

/** Supported virtual machine actions, the capability each needs and the states it may start from. */
enum ComputeAction: string
{
    case Start = 'start';
    case Stop = 'stop';
    case Reboot = 'reboot';
    case Resize = 'resize';
    case Destroy = 'destroy';
    case Recover = 'recover';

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

    /** @return list<ResourceState> */
    public function allowedFrom(): array
    {
        return match ($this) {
            self::Start => [ResourceState::Stopped],
            self::Stop, self::Reboot => [ResourceState::Running],
            self::Resize => [ResourceState::Running, ResourceState::Stopped],
            self::Destroy => [ResourceState::Running, ResourceState::Stopped, ResourceState::Error],
            self::Recover => [ResourceState::Destroyed],
        };
    }

    /** Portal permission needed in the owning customer. */
    public function portalPermission(): string
    {
        return in_array($this, [self::Start, self::Stop, self::Reboot], true) ? 'compute.operate' : 'compute.manage';
    }

    /** Whether the provider state after a successful action looks like it happened (for unknown outcomes). */
    public function happened(ResourceState $state, ?int $cpu, ?int $memory, ?int $targetCpu, ?int $targetMemory): ?bool
    {
        return match ($this) {
            self::Start => $state === ResourceState::Running ? true : ($state === ResourceState::Stopped ? false : null),
            self::Stop => $state === ResourceState::Stopped ? true : ($state === ResourceState::Running ? false : null),
            self::Reboot => $state === ResourceState::Running ? true : null,
            self::Resize => $cpu === $targetCpu && $memory === $targetMemory,
            self::Destroy => in_array($state, [ResourceState::Destroyed, ResourceState::Deleting, ResourceState::Deleted], true)
                ? true : (in_array($state, [ResourceState::Running, ResourceState::Stopped], true) ? false : null),
            self::Recover => $state === ResourceState::Stopped ? true : ($state === ResourceState::Destroyed ? false : null),
        };
    }
}
