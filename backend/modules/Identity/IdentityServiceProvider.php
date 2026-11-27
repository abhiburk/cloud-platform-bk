<?php

declare(strict_types=1);

namespace Modules\Identity;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Modules\Identity\Application\RecordStaffLogin;
use Modules\Identity\Console\CreateStaffUserCommand;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Staff and (Phase 2) portal identities, roles and permissions (ADR-0005). */
final class IdentityServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        Event::listen(Login::class, RecordStaffLogin::class);

        if ($this->app->runningInConsole()) {
            $this->commands([CreateStaffUserCommand::class]);
        }
    }
}
