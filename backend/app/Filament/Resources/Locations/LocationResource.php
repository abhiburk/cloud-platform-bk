<?php

declare(strict_types=1);

namespace App\Filament\Resources\Locations;

use App\Filament\Resources\Locations\Pages\CreateLocation;
use App\Filament\Resources\Locations\Pages\ListLocations;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Catalog\Application\Catalog;
use Modules\Catalog\Domain\Models\Location;
use Modules\Inventory\Contracts\InventoryLookup;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\ProviderConnections\Contracts\Data\InventoryKind;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Modules\Shared\Domain\Scalar;
use UnitEnum;

/** Customer-facing locations, each backed by one discovered zone of one connection (Phase 7). */
final class LocationResource extends Resource
{
    protected static ?string $model = Location::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('connection_id')->label('Provider connection')->required()->live()
                ->options(static fn (): array => self::connections()),
            Select::make('zone_item_id')->label('Zone')->required()
                ->options(static fn (Get $get): array => self::zones(Scalar::string($get('connection_id'))))
                ->helperText('Zones found by inventory synchronisation of this connection.'),
            TextInput::make('code')->required()->maxLength(50)->regex('/^[a-z0-9][a-z0-9-]*$/')->helperText('Lower-case, e.g. "mumbai-1".'),
            TextInput::make('name')->required()->maxLength(255)->helperText('What customers see, e.g. "Mumbai".'),
            TextInput::make('description')->maxLength(500),
        ]);
    }

    public static function table(Table $table): Table
    {
        $manage = static fn (): bool => auth('staff')->user()?->can('catalog.manage') === true;

        return $table
            ->columns([
                TextColumn::make('name')->searchable()->description(static fn (Location $record): string => $record->code),
                TextColumn::make('connection')->state(static fn (Location $record): string => self::connections()[$record->connection_id] ?? '—'),
                TextColumn::make('zone')->state(static fn (Location $record): string => app(InventoryLookup::class)->find($record->zone_item_id)->name ?? '—'),
                TextColumn::make('status')->badge()->color(static fn (string $state): string => $state === 'active' ? 'success' : 'gray'),
            ])
            ->defaultSort('name')
            ->recordActions([
                Action::make('deactivate')->label('Deactivate')->color('warning')->requiresConfirmation()
                    ->modalDescription('Offerings are no longer advertised here. Existing resources are not affected.')
                    ->visible(static fn (Location $record): bool => $manage() && $record->status === 'active')->authorize($manage)
                    ->action(static fn (Location $record) => app(Catalog::class)->setLocationStatus($record, 'inactive')),
                Action::make('activate')->label('Activate')->color('success')
                    ->visible(static fn (Location $record): bool => $manage() && $record->status === 'inactive')->authorize($manage)
                    ->action(static fn (Location $record) => app(Catalog::class)->setLocationStatus($record, 'active')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListLocations::route('/'), 'create' => CreateLocation::route('/create')];
    }

    /** @return array<string, string> */
    public static function connections(): array
    {
        $names = [];
        foreach (ProviderConnection::query()->orderBy('name')->get(['id', 'name']) as $connection) {
            $names[$connection->id] = $connection->name;
        }

        return $names;
    }

    /** @return array<string, string> zones of a connection not yet used by a location */
    private static function zones(string $connectionId): array
    {
        $zones = [];
        foreach (InventoryItem::query()->where('connection_id', $connectionId)->where('kind', InventoryKind::Zone->value)->whereNull('removed_at')
            ->whereNotIn('id', Location::query()->select('zone_item_id'))->orderBy('name')->get(['id', 'name']) as $zone) {
            $zones[$zone->id] = $zone->name;
        }

        return $zones;
    }
}
