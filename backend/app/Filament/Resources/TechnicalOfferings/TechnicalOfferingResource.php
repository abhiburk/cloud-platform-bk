<?php

declare(strict_types=1);

namespace App\Filament\Resources\TechnicalOfferings;

use App\Filament\Resources\TechnicalOfferings\Pages\CreateTechnicalOffering;
use App\Filament\Resources\TechnicalOfferings\Pages\EditTechnicalOffering;
use App\Filament\Resources\TechnicalOfferings\Pages\ListTechnicalOfferings;
use App\Filament\Resources\TechnicalOfferings\RelationManagers\AvailabilitiesRelationManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Application\Catalog;
use Modules\Catalog\Domain\Models\TechnicalOffering;
use Modules\Catalog\Domain\OfferingCategory;
use Modules\Shared\Domain\Scalar;
use UnitEnum;

/**
 * Technical offerings (Phase 7): what can be ordered, with which technical specification, where. No prices: the
 * CloudBill codes link each offering to CloudBill's financial catalog (verified in Phase 14).
 */
final class TechnicalOfferingResource extends Resource
{
    protected static ?string $model = TechnicalOffering::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?string $navigationLabel = 'Technical offerings';

    public static function form(Schema $schema): Schema
    {
        $is = static fn (OfferingCategory ...$categories): \Closure => static fn (Get $get): bool => in_array(OfferingCategory::tryFrom(Scalar::string($get('category'))), $categories, true);

        return $schema->components([
            Section::make('Offering')->columns(2)->schema([
                TextInput::make('code')->required()->maxLength(100)->regex('/^[a-z0-9][a-z0-9._-]{0,99}$/')->helperText('e.g. "compute.small". Used to link the CloudBill offering.'),
                TextInput::make('name')->required()->maxLength(255),
                Select::make('category')->required()->live()->disabledOn('edit')
                    ->options(array_combine(array_column(OfferingCategory::cases(), 'value'), array_map(static fn (OfferingCategory $c): string => $c->label(), OfferingCategory::cases()))),
                Textarea::make('description')->maxLength(1000)->columnSpanFull(),
            ]),
            Section::make('Technical specification')->columns(3)
                ->visible($is(OfferingCategory::Compute, OfferingCategory::Storage))
                ->schema([
                    TextInput::make('cpu_cores')->label('vCPU')->integer()->minValue(1)->required()->visible($is(OfferingCategory::Compute)),
                    TextInput::make('memory_mb')->label('Memory (MB)')->integer()->minValue(128)->required()->visible($is(OfferingCategory::Compute)),
                    TextInput::make('root_disk_gb')->label('Root disk (GB)')->integer()->minValue(1)->visible($is(OfferingCategory::Compute)),
                    TextInput::make('volume_size_gb')->label('Size (GB)')->integer()->minValue(1)->required()->visible($is(OfferingCategory::Storage)),
                ]),
            Section::make('CloudBill link')->columns(2)->description('Codes of the matching CloudBill service and offering. Prices are kept in CloudBill only.')->schema([
                TextInput::make('billing_service_code')->label('CloudBill service code')->maxLength(100),
                TextInput::make('billing_offering_code')->label('CloudBill offering code')->maxLength(100),
                Select::make('billing_policy')->label('Billing workflow')->placeholder('Tenant default')->options([
                    'none' => 'No billing integration', 'register' => 'Register after provisioning',
                    'preauthorize' => 'Preauthorise, then register', 'existing_subscription' => 'Associate with an existing subscription',
                ])->live(),
                Select::make('preauthorization_mode')->label('Preauthorisation')->placeholder('Tenant default')
                    ->options(['price_check' => 'Price check', 'credit_check' => 'Credit check'])
                    ->visible(static fn (Get $get): bool => $get('billing_policy') === 'preauthorize'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $manage = static fn (): bool => auth('staff')->user()?->can('catalog.manage') === true;

        return $table
            ->columns([
                TextColumn::make('name')->searchable()->description(static fn (TechnicalOffering $record): string => $record->code),
                TextColumn::make('category')->badge()->formatStateUsing(static fn (OfferingCategory $state): string => $state->label()),
                TextColumn::make('specification')->state(static fn (TechnicalOffering $record): string => match ($record->category) {
                    OfferingCategory::Compute => "{$record->cpu_cores} vCPU · ".round(($record->memory_mb ?? 0) / 1024, 1).' GB RAM'.($record->root_disk_gb !== null ? " · {$record->root_disk_gb} GB disk" : ''),
                    OfferingCategory::Storage => "{$record->volume_size_gb} GB",
                    default => '—',
                }),
                TextColumn::make('valid_locations')->label('Valid locations')
                    ->state(static fn (TechnicalOffering $record): string => $record->availabilities()->where('validation_status', 'valid')->count().' / '.$record->availabilities()->count()),
                TextColumn::make('status')->badge()->color(static fn (string $state): string => match ($state) {
                    'published' => 'success',
                    'draft' => 'warning',
                    default => 'gray',
                }),
                TextColumn::make('billing_offering_code')->label('CloudBill offering')->placeholder('not linked'),
            ])
            ->filters([
                SelectFilter::make('category')->options(array_combine(array_column(OfferingCategory::cases(), 'value'), array_map(static fn (OfferingCategory $c): string => $c->label(), OfferingCategory::cases()))),
                SelectFilter::make('status')->options(['draft' => 'Draft', 'published' => 'Published', 'retired' => 'Retired']),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make(),
                Action::make('publish')->label('Publish')->color('success')->requiresConfirmation()
                    ->modalDescription('Customers can order it wherever it is valid.')
                    ->visible(static fn (TechnicalOffering $record): bool => $manage() && $record->status === 'draft')->authorize($manage)
                    ->action(static function (TechnicalOffering $record, Action $action): void {
                        try {
                            app(Catalog::class)->publish($record);
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title('Cannot publish')->body(implode("\n", $exception->validator->errors()->all()))->send();
                            $action->halt();
                        }
                    }),
                Action::make('retire')->label('Retire')->color('danger')->requiresConfirmation()
                    ->modalDescription('No longer orderable. Existing resources keep running.')
                    ->visible(static fn (TechnicalOffering $record): bool => $manage() && $record->status !== 'retired')->authorize($manage)
                    ->action(static fn (TechnicalOffering $record) => app(Catalog::class)->retire($record)),
            ]);
    }

    public static function getRelations(): array
    {
        return [AvailabilitiesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTechnicalOfferings::route('/'),
            'create' => CreateTechnicalOffering::route('/create'),
            'edit' => EditTechnicalOffering::route('/{record}/edit'),
        ];
    }
}
