<?php

declare(strict_types=1);

namespace App\Modules\Identity\Listeners;

use App\Modules\Identity\Models\StaffUser;
use App\Support\Audit\Audit;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Date;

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
