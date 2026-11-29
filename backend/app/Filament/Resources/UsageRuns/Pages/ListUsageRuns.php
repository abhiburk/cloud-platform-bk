<?php

declare(strict_types=1);

namespace App\Filament\Resources\UsageRuns\Pages;

use App\Filament\Resources\CloudResources\CloudResourceResource;
use App\Filament\Resources\UsageRuns\UsageRunResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Modules\Shared\Domain\Scalar;
use Modules\Usage\Infrastructure\Jobs\CollectConnectionUsage;

final class ListUsageRuns extends ListRecords
{
    protected static string $resource = UsageRunResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('collect')->label('Collect now')
                ->visible(static fn (): bool => auth('staff')->user()?->can('inventory.sync') === true)
                ->schema([Select::make('connection_id')->label('Connection')->required()->options(static fn (): array => CloudResourceResource::names(ProviderConnection::class))])
                ->action(static function (array $data): void {
                    CollectConnectionUsage::dispatch(Scalar::string($data['connection_id'] ?? null), 'manual');
                    Notification::make()->title('Collection queued')->success()->send();
                }),
        ];
    }
}
