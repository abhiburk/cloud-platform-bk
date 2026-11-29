<?php

declare(strict_types=1);

namespace Modules\Helpdesk;

use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Helpdesk\Console\HelpdeskSlaCommand;
use Modules\Helpdesk\Domain\Models\KbArticle;
use Modules\Helpdesk\Domain\Models\Ticket;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Native ticketing, SLA and knowledge base (Phase 18, ADR-0036). */
final class HelpdeskServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();
        Relation::morphMap(['ticket' => Ticket::class, 'kb_article' => KbArticle::class]);
        if ($this->app->runningInConsole()) {
            $this->commands([HelpdeskSlaCommand::class]);
        }
    }
}
