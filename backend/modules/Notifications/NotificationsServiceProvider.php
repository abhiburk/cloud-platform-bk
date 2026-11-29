<?php

declare(strict_types=1);

namespace Modules\Notifications;

use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Notifications\Application\CustomerNotifications;
use Modules\Notifications\Application\TenantMailer;
use Modules\Notifications\Domain\Models\Announcement;
use Modules\Notifications\Domain\Models\EmailTemplate;
use Modules\Shared\Contracts\CustomerNotifier;
use Modules\Shared\Contracts\TemplatedMail;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/**
 * Customer notifications and tenant email templates (Phase 17, ADR-0035). Layer 4: recipients from Identity, brand
 * from Platform; any module notifies through the Shared contracts.
 */
final class NotificationsServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(TemplatedMail::class, TenantMailer::class);
        $this->app->bind(CustomerNotifier::class, CustomerNotifications::class);
    }

    public function boot(): void
    {
        parent::boot();
        Relation::morphMap(['email_template' => EmailTemplate::class, 'announcement' => Announcement::class]);
    }
}
