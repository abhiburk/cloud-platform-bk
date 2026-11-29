<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

/**
 * Notifications for a customer's users (Phase 16/17): in the portal and by email, as each user prefers per category.
 * Any module may tell a customer something; only users who may see that kind of thing receive it.
 */
interface CustomerNotifier
{
    /**
     * @param  string  $kind  e.g. order.completed, resource.suspended
     * @param  string|null  $permission  portal permission a member needs to receive it (null: every member)
     * @param  string|null  $link  portal path, e.g. /orders/<id>
     * @param  string|null  $template  email template (TemplatedMail) also sent to users who want email for this kind
     * @param  array<string, scalar|null>  $variables  template variables (recipient name and action link are added)
     */
    public function notify(string $customerId, string $kind, string $title, ?string $body = null, ?string $link = null, ?string $permission = null, ?string $template = null, array $variables = []): void;
}
