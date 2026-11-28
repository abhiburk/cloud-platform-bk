<?php

declare(strict_types=1);

namespace Modules\Shared;

use Modules\Shared\Console\RelayOutboxCommand;
use Modules\Shared\Infrastructure\Mail\MailOutboxHandler;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Shared kernel: errors, request ids, idempotency, outbox, inbox, audit, health (no business logic). */
final class SharedServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        config(['cloud-platform.outbox.handlers' => [
            ...config()->array('cloud-platform.outbox.handlers', []),
            'mail.send' => MailOutboxHandler::class,
        ]]);
    }

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([RelayOutboxCommand::class]);
        }
    }
}
