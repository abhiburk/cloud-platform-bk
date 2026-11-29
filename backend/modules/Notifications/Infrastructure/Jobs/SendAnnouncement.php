<?php

declare(strict_types=1);

namespace Modules\Notifications\Infrastructure\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Notifications\Application\Announcements;
use Modules\Notifications\Domain\Models\Announcement;

final class SendAnnouncement implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $announcementId) {}

    public function handle(Announcements $announcements): void
    {
        $announcement = Announcement::query()->find($this->announcementId);
        if ($announcement !== null && $announcement->status === 'sending') {
            $announcements->deliver($announcement);
        }
    }
}
