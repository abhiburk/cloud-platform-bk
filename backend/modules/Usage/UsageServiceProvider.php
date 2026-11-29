<?php

declare(strict_types=1);

namespace Modules\Usage;

use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;
use Modules\Usage\Console\CollectUsageCommand;
use Modules\Usage\Contracts\UsageFeed;
use Modules\Usage\Domain\Models\UsageCollectionRun;
use Modules\Usage\Infrastructure\EloquentUsageFeed;

/** Usage collection and normalisation (Phase 13, ADR-0031). No monetary values anywhere. */
final class UsageServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(UsageFeed::class, EloquentUsageFeed::class);
    }

    public function boot(): void
    {
        parent::boot();

        Relation::morphMap(['usage_collection_run' => UsageCollectionRun::class]);

        if ($this->app->runningInConsole()) {
            $this->commands([CollectUsageCommand::class]);
        }
    }
}
