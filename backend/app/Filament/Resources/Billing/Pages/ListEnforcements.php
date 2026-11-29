<?php

declare(strict_types=1);

namespace App\Filament\Resources\Billing\Pages;

use App\Filament\Resources\Billing\EnforcementResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;
use Modules\Lifecycle\Application\EnforcementExecutor;

final class ListEnforcements extends ListRecords
{
    protected static string $resource = EnforcementResource::class;

    public function getSubheading(): string
    {
        return 'Billing decides; this platform carries out suspend, restore and (if allowed) terminate through the provider and reports the real outcome.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('poll')->label('Check billing now')->icon('heroicon-o-arrow-path')->color('gray')
                ->visible(static fn (): bool => auth('staff')->user()?->can('billing.manage') === true)
                ->action(static function (): void {
                    try {
                        app(EnforcementExecutor::class)->run();
                        Notification::make()->title('Directives checked')->success()->send();
                    } catch (BillingUnavailable $exception) {
                        Notification::make()->title('Billing is unavailable')->body($exception->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}
