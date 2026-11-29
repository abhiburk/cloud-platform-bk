<?php

declare(strict_types=1);

namespace Modules\Webhooks\Domain;

/** Events a customer can subscribe to (Phase 20). Additive within API v1. */
final class EventCatalog
{
    public const EVENTS = [
        'order.completed' => 'An order was provisioned',
        'order.failed' => 'An order could not be provisioned',
        'operation.succeeded' => 'A change on a resource finished (start, stop, resize, …)',
        'operation.failed' => 'A change on a resource failed',
        'resource.suspended' => 'A resource was suspended',
        'resource.restored' => 'A suspended resource was restored',
        'resource.terminated' => 'A resource was terminated',
        'ticket.created' => 'A support ticket was opened',
        'ticket.replied' => 'Support replied to a ticket',
        'ticket.resolved' => 'A ticket was resolved',
        'usage.alert' => 'A usage alert threshold was reached',
        'webhook.test' => 'A test event sent from the portal',
    ];

    /** @return list<string> subscribable patterns: exact types, `group.*`, `*` */
    public static function patterns(): array
    {
        $groups = array_unique(array_map(static fn (string $type): string => strtok($type, '.').'.*', array_keys(self::EVENTS)));

        return array_values(array_merge(['*'], $groups, array_keys(self::EVENTS)));
    }
}
