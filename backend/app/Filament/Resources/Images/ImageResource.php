<?php

declare(strict_types=1);

namespace App\Filament\Resources\Images;

use App\Filament\Resources\CloudResources\CloudResourceResource;
use App\Filament\Resources\Images\Pages\CreateImage;
use App\Filament\Resources\Images\Pages\EditImage;
use App\Filament\Resources\Images\Pages\ListImages;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Catalog\Domain\Models\Image;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Modules\Shared\Domain\Scalar;
use UnitEnum;

/** Images customers may order machines from: discovered templates the provider chooses to offer (Phase 10). */
final class ImageResource extends Resource
{
    protected static ?string $model = Image::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquare3Stack3d;

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('connection_id')->label('Connection')->required()->live()->disabledOn('edit')
                ->options(static fn (): array => CloudResourceResource::names(ProviderConnection::class)),
            Select::make('template_item_id')->label('Template')->required()->searchable()->disabledOn('edit')
                ->options(static fn (Get $get): array => is_string($get('connection_id'))
                    ? array_map(Scalar::string(...), InventoryItem::query()->where('connection_id', $get('connection_id'))->where('kind', 'template')->whereNull('removed_at')->orderBy('name')->pluck('name', 'id')->all())
                    : []),
            TextInput::make('name')->label('Name customers see')->required()->maxLength(120),
            Select::make('os_family')->label('Operating system')->required()->options(['linux' => 'Linux', 'windows' => 'Windows', 'bsd' => 'BSD', 'other' => 'Other']),
            Select::make('status')->options(['active' => 'Offered', 'inactive' => 'Not offered'])->default('active')->required()->hiddenOn('create'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('os_family')->label('OS')->badge()->color('gray'),
                TextColumn::make('connection')->state(static fn (Image $i): string => CloudResourceResource::names(ProviderConnection::class)[$i->connection_id] ?? '—'),
                TextColumn::make('template')->state(static fn (Image $i): string => Scalar::string(InventoryItem::query()->whereKey($i->template_item_id)->value('name') ?? '—')),
                TextColumn::make('status')->badge()->color(static fn (string $state): string => $state === 'active' ? 'success' : 'gray'),
            ])
            ->defaultSort('name')
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListImages::route('/'),
            'create' => CreateImage::route('/create'),
            'edit' => EditImage::route('/{record}/edit'),
        ];
    }
}
