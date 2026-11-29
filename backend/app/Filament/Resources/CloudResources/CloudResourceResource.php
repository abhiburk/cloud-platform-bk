<?php

declare(strict_types=1);

namespace App\Filament\Resources\CloudResources;

use App\Filament\Resources\CloudResources\Pages\ListCloudResources;
use App\Filament\Resources\CloudResources\Pages\ViewCloudResource;
use App\Filament\Resources\Shared\RelationManagers\ResourceHistoryRelationManager;
use App\Filament\Resources\Shared\RelationManagers\SchedulesRelationManager;
use App\Filament\Resources\VirtualMachines\RelationManagers\OperationsRelationManager;
use App\Filament\Support\LifecycleActions;
use App\Filament\Support\ResourceActionButtons;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Customers\Domain\Models\Customer;
use Modules\Inventory\Domain\Models\Resource as InfraResource;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Modules\Shared\Domain\Scalar;
use UnitEnum;

/** Volumes, snapshots, backups, networks, VPCs, interfaces, public IPs and firewall rules on all connections (Phase 9). */
final class CloudResourceResource extends Resource
{
    public const TYPES = [
        'storage.volume' => 'Volume', 'storage.snapshot' => 'Snapshot', 'storage.backup' => 'Backup',
        'network.network' => 'Network', 'network.vpc' => 'VPC', 'network.interface' => 'Network interface',
        'network.public_ip' => 'Public IP', 'network.firewall_rule' => 'Firewall rule',
    ];

    protected static ?string $model = InfraResource::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Compute';

    protected static ?string $navigationLabel = 'Storage & networking';

    protected static ?string $modelLabel = 'resource';

    protected static ?string $slug = 'cloud-resources';

    public static function canViewAny(): bool
    {
        $staff = auth('staff')->user();

        return $staff?->can('storage.view') === true || $staff?->can('network.view') === true;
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
        return parent::getEloquentQuery()->whereIn('type', array_keys(self::TYPES));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('type')->state(static fn (InfraResource $r): string => self::TYPES[$r->type->value] ?? $r->type->value)->badge()->color('gray'),
                TextColumn::make('service_state')->label('Service')->badge()->color(static fn (string $state): string => match ($state) {
                    'suspended' => 'warning', 'terminated' => 'danger', default => 'success',
                }),
                TextColumn::make('management_state')->label('Managed')->badge()->color('gray')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('termination_protection')->label('Protected')->boolean()->toggleable(),
                TextColumn::make('lifecycle_state')->label('State')->badge()->color(static fn (ResourceState $state): string => match ($state) {
                    ResourceState::Available, ResourceState::Running => 'success',
                    ResourceState::Error => 'danger',
                    ResourceState::Deleted, ResourceState::Deleting => 'warning',
                    default => 'info',
                }),
                TextColumn::make('belongs_to')->label('Belongs to')->state(static fn (InfraResource $r): string => $r->parent_resource_id === null ? '—'
                    : Scalar::string(InfraResource::query()->whereKey($r->parent_resource_id)->value('name') ?? '—')),
                TextColumn::make('connection')->state(static fn (InfraResource $r): string => self::names(ProviderConnection::class)[$r->connection_id] ?? '—'),
                TextColumn::make('customer')->state(static fn (InfraResource $r): string => $r->customer_id === null ? 'Unassigned' : (self::names(Customer::class)[$r->customer_id] ?? '—')),
                TextColumn::make('missing_since')->dateTime()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')->options(self::TYPES),
                SelectFilter::make('connection_id')->label('Connection')->options(static fn (): array => self::names(ProviderConnection::class)),
                SelectFilter::make('lifecycle_state')->label('State')->options(array_combine(
                    array_map(static fn (ResourceState $s): string => $s->value, ResourceState::cases()),
                    array_map(static fn (ResourceState $s): string => ucfirst($s->value), ResourceState::cases()),
                ))->default(null),
            ])
            ->defaultSort('name')
            ->recordActions([ViewAction::make(), ActionGroup::make(self::actions())])
            ->toolbarActions([BulkActionGroup::make(LifecycleActions::bulk())]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('name'),
            TextEntry::make('type')->state(static fn (InfraResource $r): string => self::TYPES[$r->type->value] ?? $r->type->value),
            TextEntry::make('lifecycle_state')->label('State')->badge(),
            TextEntry::make('connection')->state(static fn (InfraResource $r): string => self::names(ProviderConnection::class)[$r->connection_id] ?? '—'),
            TextEntry::make('external_id')->label('Provider id')->copyable(),
            TextEntry::make('customer')->state(static fn (InfraResource $r): string => $r->customer_id === null ? 'Unassigned' : (self::names(Customer::class)[$r->customer_id] ?? '—')),
            TextEntry::make('billing_mode')->label('Billing')->badge()->color('gray'),
            TextEntry::make('observed_at')->dateTime(),
            KeyValueEntry::make('attributes')->label('Provider details')->columnSpanFull()
                ->state(static fn (InfraResource $r): array => array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '', $r->attributes)),
        ]);
    }

    /** @return list<Action> */
    public static function actions(): array
    {
        $buttons = [];
        foreach (array_keys(self::TYPES) as $type) {
            array_push($buttons, ...ResourceActionButtons::for(ResourceType::from($type)));
        }

        // One button per name; each checks the row's own type when shown and run.
        $unique = [];
        foreach ($buttons as $button) {
            $unique[$button->getName()] ??= $button;
        }

        return [...array_values($unique), ...LifecycleActions::for()];
    }

    public static function getRelations(): array
    {
        return [OperationsRelationManager::class, ResourceHistoryRelationManager::class, SchedulesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCloudResources::route('/'),
            'view' => ViewCloudResource::route('/{record}'),
        ];
    }

    /**
     * @param  class-string<Model>  $model
     * @return array<string> id => name (current tenant)
     */
    public static function names(string $model): array
    {
        return array_map(Scalar::string(...), $model::query()->orderBy('name')->pluck('name', 'id')->all());
    }
}
