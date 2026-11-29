<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

/**
 * In-portal notifications for a customer's users (Phase 16; email follows in Phase 17). Any module may tell a
 * customer something; only users who may see that kind of thing receive it.
 */
interface CustomerNotifier
{
    /**
     * @param  string  $kind  e.g. order.completed, resource.suspended
     * @param  string|null  $permission  portal permission a member needs to receive it (null: every member)
     * @param  string|null  $link  portal path, e.g. /orders/<id>
     */
    public function notify(string $customerId, string $kind, string $title, ?string $body = null, ?string $link = null, ?string $permission = null): void;
}
