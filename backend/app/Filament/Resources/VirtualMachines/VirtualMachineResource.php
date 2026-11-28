<?php

declare(strict_types=1);

namespace App\Filament\Resources\VirtualMachines;

use App\Filament\Resources\VirtualMachines\Pages\ListVirtualMachines;
use App\Filament\Resources\VirtualMachines\Pages\ViewVirtualMachine;
use App\Filament\Resources\VirtualMachines\RelationManagers\OperationsRelationManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\ComputeSize;
use Modules\Catalog\Contracts\ComputeSizes;
use Modules\Compute\Application\ComputeActions;
use Modules\Compute\Domain\ComputeAction;
use Modules\Customers\Domain\Models\Customer;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Domain\Models\Resource as InfraResource;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Modules\Shared\Domain\Exceptions\CloudPlatformException;
use Modules\Shared\Domain\Scalar;
use UnitEnum;

/** Virtual machines on all connections (Phase 8): state, owner, and actions as tracked operations. */
final class VirtualMachineResource extends Resource
{
    protected static ?string $model = InfraResource::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedServer;

    protected static string|UnitEnum|null $navigationGroup = 'Compute';

    protected static ?string $navigationLabel = 'Virtual machines';

    protected static ?string $modelLabel = 'virtual machine';

    public static function canViewAny(): bool
    {
        return auth('staff')->user()?->can('compute.view') === true;
    }

    public static function canView(Model $record): bool
    {
        return self::canViewAny();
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

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('type', ResourceType::ComputeInstance->value);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('lifecycle_state')->label('State')->badge()->color(static fn (ResourceState $state): string => self::stateColor($state)),
                TextColumn::make('connection')->state(static fn (InfraResource $record): string => self::connectionNames()[$record->connection_id] ?? '—'),
                TextColumn::make('customer')->state(static fn (InfraResource $record): string => $record->customer_id === null ? 'Unassigned' : (self::customerNames()[$record->customer_id] ?? '—')),
                TextColumn::make('attributes.cpu_cores')->label('vCPU')->placeholder('—'),
                TextColumn::make('attributes.memory_mb')->label('Memory (MB)')->placeholder('—'),
                TextColumn::make('missing_since')->label('Missing since')->dateTime()->placeholder('—')->toggleable(),
                TextColumn::make('observed_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('connection_id')->label('Connection')->options(static fn (): array => self::connectionNames()),
                SelectFilter::make('lifecycle_state')->label('State')->options(array_combine(
                    array_map(static fn (ResourceState $s): string => $s->value, ResourceState::cases()),
                    array_map(static fn (ResourceState $s): string => ucfirst($s->value), ResourceState::cases()),
                )),
            ])
            ->defaultSort('name')
            ->recordActions([ViewAction::make(), ActionGroup::make(self::actions())]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('name'),
            TextEntry::make('lifecycle_state')->label('State')->badge(),
            TextEntry::make('connection')->state(static fn (InfraResource $record): string => self::connectionNames()[$record->connection_id] ?? '—'),
            TextEntry::make('external_id')->label('Provider id')->copyable(),
            TextEntry::make('customer')->state(static fn (InfraResource $record): string => $record->customer_id === null ? 'Unassigned (map its provider account to a customer)' : (self::customerNames()[$record->customer_id] ?? '—')),
            TextEntry::make('billing_mode')->label('Billing')->badge()->color('gray'),
            TextEntry::make('observed_at')->dateTime(),
            TextEntry::make('missing_since')->dateTime()->placeholder('—'),
            KeyValueEntry::make('attributes')->label('Provider details')->columnSpanFull(),
        ]);
    }

    /** @return list<Action> */
    public static function actions(): array
    {
        $actions = [];
        foreach (ComputeAction::cases() as $action) {
            $filament = Action::make($action->value)
                ->label(ucfirst($action->value))
                ->requiresConfirmation(in_array($action, [ComputeAction::Stop, ComputeAction::Reboot, ComputeAction::Destroy], true))
                ->color($action === ComputeAction::Destroy ? 'danger' : 'gray')
                ->visible(static fn (InfraResource $record): bool => auth('staff')->user()?->can('compute.manage') === true && in_array($record->lifecycle_state, $action->allowedFrom(), true))
                ->action(static function (InfraResource $record, array $data) use ($action): void {
                    $machine = app(ResourceDirectory::class)->find($record->id);
                    try {
                        if ($machine === null) {
                            throw ValidationException::withMessages(['machine' => 'Not found.']);
                        }
                        app(ComputeActions::class)->request($machine, $action, [
                            'force' => ($data['force'] ?? false) === true,
                            'offering_id' => is_string($data['offering_id'] ?? null) ? $data['offering_id'] : null,
                        ], auth('staff')->user());
                        Notification::make()->title(ucfirst($action->value).' requested')->body('Follow it under Operations.')->success()->send();
                    } catch (CloudPlatformException|ValidationException $exception) {
                        Notification::make()->title('Not requested')->body($exception->getMessage())->danger()->send();
                    }
                });

            if ($action === ComputeAction::Stop) {
                $filament->schema([Toggle::make('force')->label('Force stop (like pulling the power)')]);
            }
            if ($action === ComputeAction::Resize) {
                $filament->schema([Select::make('offering_id')->label('New size')->required()
                    ->options(static fn (InfraResource $record): array => array_column(array_map(
                        static fn (ComputeSize $size): array => ['id' => $size->offeringId, 'label' => "{$size->offeringName} ({$size->cpuCores} vCPU, {$size->memoryMb} MB)"],
                        app(ComputeSizes::class)->available($record->connection_id, $record->zone_item_id),
                    ), 'label', 'id'))]);
            }
            $actions[] = $filament;
        }

        return $actions;
    }

    public static function getRelations(): array
    {
        return [OperationsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVirtualMachines::route('/'),
            'view' => ViewVirtualMachine::route('/{record}'),
        ];
    }

    private static function stateColor(ResourceState $state): string
    {
        return match ($state) {
            ResourceState::Running => 'success',
            ResourceState::Stopped => 'gray',
            ResourceState::Error => 'danger',
            ResourceState::Destroyed, ResourceState::Deleted, ResourceState::Deleting => 'warning',
            default => 'info',
        };
    }

    /** @return array<string> id => name */
    private static function connectionNames(): array
    {
        return array_map(Scalar::string(...), ProviderConnection::query()->orderBy('name')->pluck('name', 'id')->all());
    }

    /** @return array<string> id => name */
    private static function customerNames(): array
    {
        return array_map(Scalar::string(...), Customer::query()->pluck('name', 'id')->all());
    }
}
