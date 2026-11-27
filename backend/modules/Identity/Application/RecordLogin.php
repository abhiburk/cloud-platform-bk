<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Date;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Shared\Infrastructure\Audit\Audit;

/** Audits staff and portal sign-ins and keeps last_login_at current. */
final readonly class RecordLogin
{
    public function __construct(private Audit $audit) {}

    public function handle(Login $event): void
    {
        $user = $event->user;
        if (! $user instanceof StaffUser && ! $user instanceof PortalUser) {
            return;
        }

        $user->forceFill(['last_login_at' => Date::now()])->saveQuietly();
        $this->audit->record($user instanceof StaffUser ? 'staff.login' : 'portal_user.login', $user, actor: $user);
    }
}
