<?php

declare(strict_types=1);

namespace Modules\Notifications\Application;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Date;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Notifications\Domain\Models\Announcement;
use Modules\Notifications\Infrastructure\Jobs\SendAnnouncement;
use Modules\Shared\Contracts\CustomerNotifier;
use Modules\Shared\Infrastructure\Audit\Audit;

/** Operational announcements from staff to customers (Phase 17): in the portal, and by email unless users opted out. */
final readonly class Announcements
{
    public function __construct(private CustomerNotifier $notifier, private CustomerDirectory $customers, private Audit $audit) {}

    /** Queues the sending once; a second call does nothing. */
    public function send(Announcement $announcement, ?Authenticatable $actor): void
    {
        if (Announcement::query()->whereKey($announcement->id)->where('status', 'draft')->update(['status' => 'sending']) !== 1) {
            return;
        }
        $this->audit->record('announcement.sent', $announcement, ['title' => $announcement->title, 'audience' => $announcement->audience], $actor);
        SendAnnouncement::dispatch($announcement->id);
    }

    public function deliver(Announcement $announcement): void
    {
        $active = $this->customers->activeCustomerIds();
        $targets = $announcement->audience === 'all' ? $active : array_values(array_intersect($announcement->customer_ids, $active));
        foreach ($targets as $customerId) {
            $this->notifier->notify($customerId, 'announcement', $announcement->title, $announcement->message, '/notifications', null,
                $announcement->send_email ? 'announcement' : null, ['title' => $announcement->title, 'message' => $announcement->message]);
        }
        $announcement->forceFill(['status' => 'sent', 'sent_at' => Date::now(), 'recipients' => count($targets)])->save();
    }
}
