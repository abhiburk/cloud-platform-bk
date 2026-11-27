<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Date;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Shared\Infrastructure\Audit\Audit;

/** Audits staff sign-ins and keeps last_login_at current. */
final readonly class RecordStaffLogin
{
    public function __construct(private Audit $audit) {}

    public function handle(Login $event): void
    {
        if (! $event->user instanceof StaffUser) {
            return;
        }

        $event->user->forceFill(['last_login_at' => Date::now()])->saveQuietly();
        $this->audit->record('staff.login', $event->user, actor: $event->user);
    }
}
