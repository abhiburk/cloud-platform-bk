<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Widgets\AttentionWidget;
use App\Filament\Widgets\ConnectionHealthWidget;
use App\Filament\Widgets\SystemStatusWidget;
use Filament\Pages\Dashboard as BaseDashboard;

/** Operations overview (Phase 19): system status, what needs attention, each provider connection on its own. */
final class Dashboard extends BaseDashboard
{
    public function getWidgets(): array
    {
        return [SystemStatusWidget::class, AttentionWidget::class, ConnectionHealthWidget::class];
    }

    public function getColumns(): int
    {
        return 1;
    }
}
