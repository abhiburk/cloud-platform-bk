<?php

declare(strict_types=1);

namespace App\Filament\Resources\TechnicalOfferings\RelationManagers;

use App\Filament\Resources\Locations\LocationResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Catalog\Application\Catalog;
use Modules\Catalog\Domain\Models\Location;
use Modules\Catalog\Domain\Models\OfferingAvailability;
use Modules\Catalog\Domain\Models\TechnicalOffering;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\Shared\Domain\Scalar;

/** Where the offering is available and which provider item realises it there, with validation results. */
final class AvailabilitiesRelationManager extends RelationManager
{
    protected static string $relationship = 'availabilities';

    protected static ?string $title = 'Availability';

    public function table(Table $table): Table
    {
        $manage = static fn (): bool => auth('staff')->user()?->can('catalog.manage') === true;
        $offering = function (): TechnicalOffering {
            /** @var TechnicalOffering $offering */
            $offering = $this->getOwnerRecord();

            return $offering;
        };

        return $table
            ->columns([
                TextColumn::make('location.name')->label('Location'),
                TextColumn::make('connection')->state(static fn (OfferingAvailability $record): string => LocationResource::connections()[$record->connection_id] ?? '—'),
                TextColumn::make('provider_item')->label('Provider item')
                    ->state(static fn (OfferingAvailability $record): string => $record->provider_item_id === null ? '—' : (InventoryItem::query()->find($record->provider_item_id)->name ?? '—')),
                TextColumn::make('validation_status')->label('Validation')->badge()
                    ->color(static fn (string $state): string => match ($state) {
                        'valid' => 'success',
                        'invalid' => 'danger',
                        default => 'warning',
                    })
                    ->description(static fn (OfferingAvailability $record): ?string => $record->validation_errors === [] ? null : implode(' ', $record->validation_errors))
                    ->wrap(),
                TextColumn::make('validated_at')->label('Checked')->since(),
            ])
            ->headerActions([
                Action::make('add')->label('Make available')->icon('heroicon-o-plus')->visible($manage)->authorize($manage)
                    ->schema([
                        Select::make('location_id')->label('Location')->required()->live()
                            ->options(static fn (): array => Location::query()->orderBy('name')->pluck('name', 'id')->all()),
                        Select::make('provider_item_id')->label('Provider item')
                            ->visible(static fn (): bool => $offering()->category->providerKind() !== null)
                            ->required(static fn (): bool => $offering()->category->providerKind() !== null)
                            ->helperText(static fn (): string => ($offering()->category->providerKind()?->label() ?? 'Item').' of the location\'s connection, as discovered.')
                            ->options(static function (Get $get) use ($offering): array {
                                $location = Location::query()->find(Scalar::string($get('location_id')));
                                $kind = $offering()->category->providerKind();
                                if ($location === null || $kind === null) {
                                    return [];
                                }

                                return InventoryItem::query()->where('connection_id', $location->connection_id)->where('kind', $kind->value)
                                    ->whereNull('removed_at')->orderBy('name')->pluck('name', 'id')->all();
                            }),
                    ])
                    ->action(static fn (array $data) => app(Catalog::class)->makeAvailable(
                        $offering(),
                        Location::query()->findOrFail(Scalar::string($data['location_id'] ?? null)),
                        Scalar::nullableString($data['provider_item_id'] ?? null),
                    )),
                Action::make('revalidate')->label('Check again')->icon('heroicon-o-arrow-path')->color('gray')->visible($manage)->authorize($manage)
                    ->action(static fn () => app(Catalog::class)->revalidate($offering()->availabilities()->get())),
            ])
            ->recordActions([
                Action::make('remove')->label('Remove')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()->visible($manage)->authorize($manage)
                    ->action(static fn (OfferingAvailability $record) => app(Catalog::class)->removeAvailability($record)),
            ]);
    }
}
