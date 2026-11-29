<?php

declare(strict_types=1);

namespace App\Filament\Resources\UsageRuns;

use App\Filament\Resources\CloudResources\CloudResourceResource;
use App\Filament\Resources\UsageRuns\Pages\ListUsageRuns;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Modules\Usage\Domain\Models\UsageCollectionRun;
use UnitEnum;

/** Usage collection batches per connection (Phase 13): windows read, counts, failed days. */
final class UsageRunResource extends Resource
{
    protected static ?string $model = UsageCollectionRun::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Usage';

    protected static ?string $navigationLabel = 'Collection runs';

    protected static ?string $modelLabel = 'usage collection run';

    public static function canViewAny(): bool
    {
        return auth('staff')->user()?->can('inventory.view') === true;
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

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('started_at')->dateTime()->sortable(),
                TextColumn::make('connection')->state(static fn (UsageCollectionRun $r): string => CloudResourceResource::names(ProviderConnection::class)[$r->connection_id] ?? '—'),
                TextColumn::make('trigger')->badge()->color('gray'),
                TextColumn::make('window')->state(static fn (UsageCollectionRun $r): string => $r->window_from->toDateString().' → '.$r->window_to->toDateString()),
                TextColumn::make('status')->badge()->color(static fn (string $state): string => match ($state) {
                    'succeeded' => 'success', 'running' => 'info', 'partially_failed' => 'warning', default => 'danger',
                }),
                TextColumn::make('counts')->label('Fetched / new / duplicate / corrected / unmapped')
                    ->state(static fn (UsageCollectionRun $r): string => implode(' / ', array_map(static fn (string $k): string => (string) ($r->counts[$k] ?? 0), ['fetched', 'created', 'duplicate', 'corrected', 'unmapped']))),
                TextColumn::make('failed_windows')->label('Failed days')->state(static fn (UsageCollectionRun $r): string => implode(', ', array_column($r->failed_windows, 'day')) ?: '—')->wrap(),
            ])
            ->filters([SelectFilter::make('status')->options(['succeeded' => 'Succeeded', 'partially_failed' => 'Partially failed', 'failed' => 'Failed', 'running' => 'Running'])])
            ->defaultSort('started_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListUsageRuns::route('/')];
    }
}
