<?php

declare(strict_types=1);

namespace Modules\Notifications\Application;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Modules\Identity\Contracts\CustomerRecipients;
use Modules\Notifications\Domain\Models\PortalNotification;
use Modules\Platform\Contracts\PortalUrls;
use Modules\Shared\Contracts\CustomerNotifier;
use Modules\Shared\Contracts\TemplatedMail;

/** In-portal and email notifications per recipient and preference (Phase 17). */
final readonly class CustomerNotifications implements CustomerNotifier
{
    public function __construct(private CustomerRecipients $recipients, private TemplatedMail $mail, private PortalUrls $urls) {}

    public function notify(string $customerId, string $kind, string $title, ?string $body = null, ?string $link = null, ?string $permission = null, ?string $template = null, array $variables = []): void
    {
        $category = Preferences::categoryOf($kind);
        foreach ($this->recipients->recipients($customerId, $permission) as $recipient) {
            $wants = Preferences::for($recipient->portalUserId, $category);
            if ($wants['portal']) {
                PortalNotification::query()->create([
                    'portal_user_id' => $recipient->portalUserId, 'customer_id' => $customerId, 'kind' => Str::limit($kind, 60, ''),
                    'title' => Str::limit($title, 195), 'body' => $body === null ? null : Str::limit($body, 990), 'link' => $link, 'created_at' => Date::now(),
                ]);
            }
            if ($template !== null && $wants['email']) {
                $this->mail->send($template, $recipient->email, ['name' => $recipient->name, 'action_url' => $this->urls->to($link ?? '/')] + $variables, $recipient->locale, $customerId);
            }
        }
    }
}
