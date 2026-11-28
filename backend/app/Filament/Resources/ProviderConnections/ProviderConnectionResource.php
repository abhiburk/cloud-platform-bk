<?php

declare(strict_types=1);

namespace App\Filament\Resources\ProviderConnections;

use App\Filament\Resources\InventoryItems\InventoryItemResource;
use App\Filament\Resources\ProviderConnections\Pages\CreateProviderConnection;
use App\Filament\Resources\ProviderConnections\Pages\EditProviderConnection;
use App\Filament\Resources\ProviderConnections\Pages\ListProviderConnections;
use App\Filament\Resources\ProviderConnections\RelationManagers\CapabilitiesRelationManager;
use App\Filament\Resources\ProviderConnections\RelationManagers\HealthChecksRelationManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Inventory\Domain\Models\InventorySyncState;
use Modules\Inventory\Infrastructure\Jobs\SyncConnectionInventory;
use Modules\ProviderConnections\Application\ConnectionHealthChecker;
use Modules\ProviderConnections\Application\ProviderConnections;
use Modules\ProviderConnections\Contracts\Data\FieldDefinition;
use Modules\ProviderConnections\Domain\ConnectionStatus;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Modules\ProviderConnections\Infrastructure\ConfigProviderRegistry;
use Modules\Shared\Domain\Scalar;
use UnitEnum;

/**
 * Provider connections of this tenant (ProviderConnectionPolicy). Credential fields come from the provider type's
 * definition; stored credentials are never shown, only replaced ("Rotate credentials").
 */
final class ProviderConnectionResource extends Resource
{
    protected static ?string $model = ProviderConnection::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedServerStack;

    protected static string|UnitEnum|null $navigationGroup = 'Infrastructure';

    protected static ?string $navigationLabel = 'Provider connections';

    protected static ?string $modelLabel = 'provider connection';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('provider_type')->label('Provider type')->required()->live()->disabledOn('edit')
                ->options(static fn (): array => self::typeOptions())
                ->helperText(static fn (): ?string => self::typeOptions() === [] ? 'No provider types are installed yet. CloudStack arrives in Phase 4.' : null),
            TextInput::make('name')->required()->maxLength(100)->helperText('e.g. "CloudStack Mumbai". Unique within your organisation.'),
            TextInput::make('endpoint_url')->label('API endpoint')->required()->url()->maxLength(2048),
            Section::make('Credentials')->visibleOn('create')
                ->description('Stored encrypted with a dedicated key; never shown again.')
                ->schema(static fn (Get $get): array => self::fields(Scalar::string($get('provider_type')), 'credentials')),
            Section::make('Settings')
                ->schema(static fn (Get $get, ?ProviderConnection $record): array => self::fields($record->provider_type ?? Scalar::string($get('provider_type')), 'config')),
        ]);
    }

    public static function table(Table $table): Table
    {
        $manage = static fn (): bool => auth('staff')->user()?->can('connections.manage') === true;

        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('provider_type')->label('Type')->formatStateUsing(static fn (string $state): string => self::typeOptions()[$state] ?? $state),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(static fn (ConnectionStatus $state): string => ucfirst(str_replace('_', ' ', $state->value)))
                    ->color(static fn (ConnectionStatus $state): string => match ($state) {
                        ConnectionStatus::Active => 'success',
                        ConnectionStatus::Degraded, ConnectionStatus::Pending => 'warning',
                        ConnectionStatus::Disabled => 'gray',
                        default => 'danger',
                    })
                    ->description(static fn (ProviderConnection $record): ?string => $record->status_message),
                TextColumn::make('last_checked_at')->label('Last check')->since()->placeholder('never'),
                TextColumn::make('last_healthy_at')->label('Last healthy')->since()->placeholder('never'),
                TextColumn::make('provider_version')->label('Version')->placeholder('—'),
                TextColumn::make('inventory_synced')->label('Inventory synced')
                    ->state(static fn (ProviderConnection $record): ?string => InventorySyncState::query()->find($record->id)?->last_success_at?->diffForHumans())
                    ->description(static fn (ProviderConnection $record): ?string => InventorySyncState::query()->find($record->id)?->last_status)
                    ->placeholder('never'),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make(),
                Action::make('sync')->label('Sync inventory')->icon('heroicon-o-arrow-path')
                    ->visible(static fn (ProviderConnection $record): bool => auth('staff')->user()?->can('inventory.sync') === true && $record->status->acceptsWork())
                    ->authorize(static fn (): bool => auth('staff')->user()?->can('inventory.sync') === true)
                    ->action(static function (ProviderConnection $record): void {
                        SyncConnectionInventory::dispatch($record->id, 'manual');
                        Notification::make()->success()->title('Synchronisation queued')->body('See Infrastructure → Synchronisation runs.')->send();
                    }),
                Action::make('inventory')->label('Inventory')->icon('heroicon-o-circle-stack')->color('gray')
                    ->visible(static fn (): bool => auth('staff')->user()?->can('inventory.view') === true)
                    ->url(static fn (ProviderConnection $record): string => InventoryItemResource::getUrl('index', ['filters' => ['connection_id' => ['value' => $record->id]]])),
                Action::make('test')->label('Test now')->icon('heroicon-o-signal')->visible($manage)->authorize($manage)
                    ->action(static function (ProviderConnection $record): void {
                        $check = app(ConnectionHealthChecker::class)->check($record);
                        $notification = Notification::make()->title($check->outcome === 'ok' ? 'Connection healthy' : 'Connection check failed')
                            ->body($check->message ?? ($check->provider_version !== null ? "Provider version {$check->provider_version}" : null));
                        ($check->outcome === 'ok' ? $notification->success() : $notification->danger())->send();
                    }),
                Action::make('rotate')->label('Rotate credentials')->icon('heroicon-o-key')->visible($manage)->authorize($manage)
                    ->schema(static fn (ProviderConnection $record): array => self::fields($record->provider_type, null))
                    ->action(static function (ProviderConnection $record, array $data): void {
                        app(ProviderConnections::class)->rotateCredentials($record, Scalar::map($data));
                        Notification::make()->success()->title('Credentials replaced; checking the connection.')->send();
                    }),
                Action::make('disable')->label('Disable')->icon('heroicon-o-pause')->color('danger')->requiresConfirmation()
                    ->modalDescription('No work is sent to a disabled connection. Its resources are kept.')
                    ->visible(static fn (ProviderConnection $record): bool => $manage() && $record->status !== ConnectionStatus::Disabled)->authorize($manage)
                    ->action(static fn (ProviderConnection $record) => app(ProviderConnections::class)->setEnabled($record, false)),
                Action::make('enable')->label('Enable')->icon('heroicon-o-play')
                    ->visible(static fn (ProviderConnection $record): bool => $manage() && $record->status === ConnectionStatus::Disabled)->authorize($manage)
                    ->action(static fn (ProviderConnection $record) => app(ProviderConnections::class)->setEnabled($record, true)),
            ]);
    }

    public static function getRelations(): array
    {
        return [CapabilitiesRelationManager::class, HealthChecksRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProviderConnections::route('/'),
            'create' => CreateProviderConnection::route('/create'),
            'edit' => EditProviderConnection::route('/{record}/edit'),
        ];
    }

    /** @return array<string, string> */
    public static function typeOptions(): array
    {
        return array_map(static fn ($definition): string => $definition->label, app(ConfigProviderRegistry::class)->types());
    }

    /**
     * Form fields for a provider type's credentials or settings, under `$group.` (null = top level).
     *
     * @return list<TextInput>
     */
    public static function fields(string $type, ?string $group): array
    {
        $definition = app(ConfigProviderRegistry::class)->definition($type);
        if ($definition === null) {
            return [];
        }

        $fields = $group === 'config' ? $definition->configFields : $definition->credentialFields;

        return array_map(static function (FieldDefinition $field) use ($group): TextInput {
            $input = TextInput::make(($group === null ? '' : "{$group}.").$field->name)->label($field->label)->helperText($field->help)
                ->required(in_array('required', $field->rules, true));

            return $field->secret ? $input->password()->revealable() : $input;
        }, $fields);
    }
}
