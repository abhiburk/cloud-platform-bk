<?php

declare(strict_types=1);

namespace App\Filament\Resources\InventoryItems;

use App\Filament\Resources\InventoryItems\Pages\ListInventoryItems;
use App\Filament\Resources\InventoryItems\Pages\ViewInventoryItem;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\ProviderConnections\Contracts\Data\InventoryKind;
use Modules\ProviderConnections\Contracts\Data\InventoryStatus;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use UnitEnum;

/** Read-only infrastructure inventory, filterable per connection (Phase 5). Synchronisation is the only writer. */
final class InventoryItemResource extends Resource
{
    protected static ?string $model = InventoryItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Infrastructure';

    protected static ?string $navigationLabel = 'Inventory';

    protected static ?string $modelLabel = 'inventory item';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->description(static fn (InventoryItem $record): string => $record->external_id),
                TextColumn::make('kind')->badge()->formatStateUsing(static fn (InventoryKind $state): string => $state->label())->sortable(),
                TextColumn::make('connection')->state(static fn (InventoryItem $record): string => self::connectionNames()[$record->connection_id] ?? '—'),
                TextColumn::make('status')->badge()->formatStateUsing(static fn (InventoryStatus $state): string => ucfirst($state->value))
                    ->color(static fn (InventoryStatus $state): string => match ($state) {
                        InventoryStatus::Available => 'success',
                        InventoryStatus::Disabled => 'gray',
                        InventoryStatus::Unavailable => 'danger',
                        InventoryStatus::Unknown => 'warning',
                    })
                    ->description(static fn (InventoryItem $record): ?string => $record->provider_state),
                TextColumn::make('zone.name')->label('Zone')->placeholder('—'),
                TextColumn::make('parent.name')->label('Parent')->placeholder('—'),
                TextColumn::make('presence')->label('Presence')->badge()
                    ->state(static fn (InventoryItem $record): string => match (true) {
                        $record->removed_at !== null => 'Removed',
                        $record->missing_since !== null => "Missing ({$record->missed_syncs}×)",
                        default => 'Present',
                    })
                    ->color(static fn (string $state): string => $state === 'Present' ? 'success' : ($state === 'Removed' ? 'danger' : 'warning')),
                TextColumn::make('last_seen_at')->label('Last seen')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('connection_id')->label('Connection')->options(static fn (): array => self::connectionNames()),
                SelectFilter::make('kind')->options(array_combine(
                    array_map(static fn (InventoryKind $kind): string => $kind->value, InventoryKind::cases()),
                    array_map(static fn (InventoryKind $kind): string => $kind->label(), InventoryKind::cases()),
                )),
                SelectFilter::make('status')->options(array_combine(
                    array_map(static fn (InventoryStatus $status): string => $status->value, InventoryStatus::cases()),
                    array_map(static fn (InventoryStatus $status): string => ucfirst($status->value), InventoryStatus::cases()),
                )),
                TernaryFilter::make('removed')->label('Removed items')->placeholder('Hide removed')->trueLabel('Only removed')->falseLabel('Hide removed')
                    ->queries(
                        true: static fn (Builder $query) => $query->whereNotNull('removed_at'),
                        false: static fn (Builder $query) => $query->whereNull('removed_at'),
                        blank: static fn (Builder $query) => $query->whereNull('removed_at'),
                    ),
                TernaryFilter::make('missing')->label('Missing at last sync')
                    ->queries(
                        true: static fn (Builder $query) => $query->whereNotNull('missing_since'),
                        false: static fn (Builder $query) => $query->whereNull('missing_since'),
                    ),
            ])
            ->defaultSort('name')
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('name'),
            TextEntry::make('external_id')->label('Provider id')->copyable(),
            TextEntry::make('kind')->formatStateUsing(static fn (InventoryKind $state): string => $state->label()),
            TextEntry::make('connection')->state(static fn (InventoryItem $record): string => self::connectionNames()[$record->connection_id] ?? '—'),
            TextEntry::make('status')->formatStateUsing(static fn (InventoryStatus $state): string => ucfirst($state->value)),
            TextEntry::make('provider_state')->placeholder('—'),
            TextEntry::make('zone.name')->label('Zone')->placeholder('—'),
            TextEntry::make('parent.name')->label('Parent')->placeholder('—'),
            TextEntry::make('first_seen_at')->dateTime(),
            TextEntry::make('last_seen_at')->dateTime(),
            TextEntry::make('missing_since')->dateTime()->placeholder('—'),
            TextEntry::make('removed_at')->dateTime()->placeholder('—'),
            KeyValueEntry::make('attributes')->label('Provider details')->columnSpanFull()
                ->state(static fn (InventoryItem $record): array => array_map(
                    static fn (mixed $value): string => is_array($value) ? implode(', ', array_map(strval(...), array_filter($value, is_scalar(...)))) : (is_bool($value) ? ($value ? 'yes' : 'no') : (is_scalar($value) ? (string) $value : '—')),
                    $record->attributes,
                )),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInventoryItems::route('/'),
            'view' => ViewInventoryItem::route('/{record}'),
        ];
    }

    /** @return array<string, string> connection id => name, current tenant only (no static cache: tenants differ per request) */
    private static function connectionNames(): array
    {
        $names = [];
        foreach (ProviderConnection::query()->orderBy('name')->get(['id', 'name']) as $connection) {
            $names[$connection->id] = $connection->name;
        }

        return $names;
    }
}
