<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Support\Operations\OperationalOverview;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** System health and maintenance facts: database, Redis, queue, scheduler, Horizon, version, migrations. */
final class SystemStatusWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = '60s';

    protected ?string $heading = 'System';

    public static function canView(): bool
    {
        return auth('staff')->user()?->can('ops.view') === true;
    }

    protected function getStats(): array
    {
        $overview = app(OperationalOverview::class);
        $stats = [];
        foreach ($overview->checks() as $name => $ok) {
            $stats[] = Stat::make(ucfirst($name), $ok ? 'OK' : 'Failing')->color($ok ? 'success' : 'danger')
                ->description($ok ? null : match ($name) {
                    'database' => 'The database does not answer.',
                    'redis' => 'Redis (cache, queues) does not answer.',
                    'queue' => 'Jobs cannot be queued.',
                    'scheduler' => 'No scheduler heartbeat: scheduled work (sync, billing, SLA) is not running.',
                    default => 'Check failed.',
                });
        }
        $m = $overview->maintenance();
        $stats[] = Stat::make('Workers (Horizon)', ucfirst($m['horizon']))->color($m['horizon'] === 'running' ? 'success' : 'warning')
            ->description($m['horizon'] === 'running' ? null : 'Queued jobs are not being processed.');
        $stats[] = Stat::make('Version', $m['version'])
            ->description(($m['maintenance'] ? 'Maintenance mode is ON. ' : '').($m['pending_migrations'] > 0 ? "{$m['pending_migrations']} migration(s) not applied." : 'Database up to date.'))
            ->color($m['maintenance'] || $m['pending_migrations'] > 0 ? 'warning' : 'gray');

        return $stats;
    }
}
