<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/** Normalised lifecycle state an adapter maps provider states to (docs/RESOURCE_LIFECYCLE.md §1). */
enum ResourceState: string
{
    case Provisioning = 'provisioning';
    /** Changing state on the provider (starting, stopping, migrating…). */
    case Transitioning = 'transitioning';
    case Running = 'running';
    /** Ready for use (volumes, networks, IPs, snapshots, rules: resources without a power state). */
    case Available = 'available';
    case Stopped = 'stopped';
    case Suspended = 'suspended';
    case Error = 'error';
    /** Destroyed but recoverable (not yet expunged). */
    case Destroyed = 'destroyed';
    case Deleting = 'deleting';
    case Deleted = 'deleted';
    case Unknown = 'unknown';
}
