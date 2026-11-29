<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Support\Operations\OperationalOverview;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Failures and things waiting for a person, each linking to where it can be understood and fixed. */
final class AttentionWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = '60s';

    protected ?string $heading = 'Needs attention';

    public static function canView(): bool
    {
        return auth('staff')->user()?->can('ops.view') === true;
    }

    protected function getStats(): array
    {
        return array_map(static fn (array $item): Stat => Stat::make($item['label'], (string) $item['count'])
            ->color($item['count'] > 0 ? 'danger' : 'success')->description($item['count'] > 0 ? $item['hint'] : 'Nothing to do')
            ->url($item['url']), app(OperationalOverview::class)->attention());
    }
}
