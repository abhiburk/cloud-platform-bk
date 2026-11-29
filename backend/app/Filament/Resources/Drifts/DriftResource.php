<?php

declare(strict_types=1);

namespace App\Filament\Resources\Drifts;

use App\Filament\Resources\CloudResources\CloudResourceResource;
use App\Filament\Resources\Drifts\Pages\ListDrifts;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Inventory\Domain\Models\Resource as InfraResource;
use Modules\Lifecycle\Application\DriftDetector;
use Modules\Lifecycle\Domain\Models\ResourceDrift;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Modules\Shared\Domain\Scalar;
use UnitEnum;

/** Where infrastructure and decisions disagree (Phase 11): open drifts first, acknowledge what needs no action. */
final class DriftResource extends Resource
{
    protected static ?string $model = ResourceDrift::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static string|UnitEnum|null $navigationGroup = 'Compute';

    protected static ?string $navigationLabel = 'Drift';

    protected static ?string $modelLabel = 'drift';

    public static function canViewAny(): bool
    {
        return auth('staff')->user()?->can('lifecycle.manage') === true;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $open = ResourceDrift::query()->where('status', 'open')->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('detected_at')->dateTime()->sortable(),
                TextColumn::make('resource')->state(static fn (ResourceDrift $d): string => Scalar::string(InfraResource::query()->whereKey($d->resource_id)->value('name') ?? '—')),
                TextColumn::make('connection')->state(static fn (ResourceDrift $d): string => CloudResourceResource::names(ProviderConnection::class)[$d->connection_id] ?? '—'),
                TextColumn::make('kind')->badge()->color('warning'),
                TextColumn::make('details')->wrap(),
                TextColumn::make('status')->badge()->color(static fn (string $state): string => $state === 'open' ? 'danger' : 'success'),
                TextColumn::make('resolution')->placeholder('—'),
            ])
            ->filters([SelectFilter::make('status')->options(['open' => 'Open', 'resolved' => 'Resolved'])->default('open')])
            ->defaultSort('detected_at', 'desc')
            ->recordActions([
                Action::make('acknowledge')->requiresConfirmation()
                    ->modalDescription('Marks the drift as handled. It is detected again if the condition is still there after the next synchronisation.')
                    ->visible(static fn (ResourceDrift $record): bool => $record->status === 'open')
                    ->action(static function (ResourceDrift $record): void {
                        $staff = auth('staff')->user();
                        if ($staff instanceof StaffUser) {
                            app(DriftDetector::class)->acknowledge($record, $staff);
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListDrifts::route('/')];
    }
}
