<?php

declare(strict_types=1);

namespace Modules\Usage\Infrastructure\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Usage\Application\UsageAlerts;
use Modules\Usage\Application\UsageCollector;
use Modules\Usage\Application\UsageReconciler;

/** Collects, then reconciles, one connection's usage; one at a time per connection. */
final class CollectConnectionUsage implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly string $connectionId, public readonly string $trigger = 'scheduled')
    {
        $this->onQueue('sync');
    }

    public function uniqueId(): string
    {
        return $this->connectionId;
    }

    public function handle(UsageCollector $collector, UsageReconciler $reconciler): void
    {
        if ($collector->collect($this->connectionId, $this->trigger) !== null) {
            $reconciler->reconcile($this->connectionId);
            app(UsageAlerts::class)->evaluate();
        }
    }
}
