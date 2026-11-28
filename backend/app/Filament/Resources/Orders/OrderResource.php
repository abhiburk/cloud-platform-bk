<?php

declare(strict_types=1);

namespace App\Filament\Resources\Orders;

use App\Filament\Resources\CloudResources\CloudResourceResource;
use App\Filament\Resources\Operations\OperationResource;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Modules\Billing\Contracts\BillingWorkflow;
use Modules\Catalog\Domain\Models\Location;
use Modules\Catalog\Domain\Models\TechnicalOffering;
use Modules\Customers\Domain\Models\Customer;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Orchestration\Application\OrderService;
use Modules\Orchestration\Contracts\OrderStatus;
use Modules\Orchestration\Domain\Models\Order;
use Modules\Shared\Domain\Exceptions\CloudPlatformException;
use UnitEnum;

/** Orders of all customers (Phase 10): status, billing workflow, provisioning operation, resulting resource. */
final class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static string|UnitEnum|null $navigationGroup = 'Compute';

    protected static ?int $navigationSort = -1;

    public static function canViewAny(): bool
    {
        return auth('staff')->user()?->can('orders.view') === true;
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

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Placed')->dateTime()->sortable(),
                TextColumn::make('name')->searchable(),
                TextColumn::make('category')->badge()->color('gray'),
                TextColumn::make('customer')->state(static fn (Order $o): string => CloudResourceResource::names(Customer::class)[$o->customer_id] ?? '—'),
                TextColumn::make('status')->badge()->color(static fn (OrderStatus $state): string => match ($state) {
                    OrderStatus::Completed => 'success',
                    OrderStatus::Failed, OrderStatus::Rejected => 'danger',
                    OrderStatus::Cancelled => 'gray',
                    OrderStatus::AwaitingPreauthorization => 'warning',
                    default => 'info',
                }),
                TextColumn::make('billing_policy')->label('Billing')->badge()->color('gray'),
                TextColumn::make('requested_by_type')->label('By'),
                TextColumn::make('error_message')->limit(60)->placeholder('—')->wrap(),
            ])
            ->filters([
                SelectFilter::make('status')->options(array_combine(
                    array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases()),
                    array_map(static fn (OrderStatus $s): string => ucfirst(str_replace('_', ' ', $s->value)), OrderStatus::cases()),
                )),
                SelectFilter::make('category')->options(['compute' => 'Compute', 'storage' => 'Storage', 'network' => 'Network', 'vpc' => 'VPC', 'public_ip' => 'Public IP']),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([ViewAction::make(), ...self::changes()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('name'),
            TextEntry::make('status')->badge(),
            TextEntry::make('category'),
            TextEntry::make('customer')->state(static fn (Order $o): string => CloudResourceResource::names(Customer::class)[$o->customer_id] ?? '—'),
            TextEntry::make('offering')->state(static fn (Order $o): string => CloudResourceResource::names(TechnicalOffering::class)[$o->offering_id] ?? '—'),
            TextEntry::make('location')->state(static fn (Order $o): string => CloudResourceResource::names(Location::class)[$o->location_id] ?? '—'),
            TextEntry::make('billing_policy')->label('Billing workflow'),
            TextEntry::make('billing_status')->label('Billing registration')->state(static fn (Order $o): string => $o->resource_id === null ? '—'
                : (app(BillingWorkflow::class)->registrationFor($o->resource_id)->status ?? 'not needed')),
            TextEntry::make('subscription_reference')->placeholder('—'),
            TextEntry::make('attempts'),
            TextEntry::make('requested_by_type')->label('Placed by'),
            TextEntry::make('operation_id')->label('Provisioning operation')->placeholder('—')
                ->url(static fn (Order $o): ?string => $o->operation_id === null ? null : OperationResource::getUrl('view', ['record' => $o->operation_id])),
            TextEntry::make('resource_id')->label('Resource')->placeholder('—'),
            TextEntry::make('error_code')->placeholder('—'),
            TextEntry::make('error_message')->placeholder('—')->columnSpanFull(),
            KeyValueEntry::make('parameters')->state(static fn (Order $o): array => array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : (string) json_encode($v), $o->parameters))->columnSpanFull(),
            RepeatableEntry::make('events')->label('History')->columnSpanFull()->columns(3)
                ->schema([TextEntry::make('created_at')->dateTime(), TextEntry::make('status')->badge(), TextEntry::make('message')]),
        ]);
    }

    /** @return list<Action> */
    public static function changes(): array
    {
        $run = static function (Order $record, string $what): void {
            $staff = auth('staff')->user();
            try {
                if (! $staff instanceof StaffUser) {
                    throw new AuthorizationException;
                }
                $what === 'retry' ? app(OrderService::class)->retry($record, $staff, staff: true) : app(OrderService::class)->cancel($record, $staff, staff: true);
                Notification::make()->title($what === 'retry' ? 'Retry requested' : 'Order cancelled')->success()->send();
            } catch (CloudPlatformException|AuthorizationException $exception) {
                Notification::make()->title('Not done')->body($exception->getMessage())->danger()->send();
            }
        };
        $manage = static fn (): bool => auth('staff')->user()?->can('orders.manage') === true;

        return [
            Action::make('retry')->requiresConfirmation()->modalDescription('Retry runs every check again. After an unknown outcome, first check on the provider that nothing was created.')
                ->visible(static fn (Order $record): bool => $manage() && $record->status === OrderStatus::Failed)
                ->action(static fn (Order $record) => $run($record, 'retry')),
            Action::make('cancel')->color('danger')->requiresConfirmation()
                ->visible(static fn (Order $record): bool => $manage() && in_array($record->status, [OrderStatus::Received, OrderStatus::AwaitingPreauthorization], true))
                ->action(static fn (Order $record) => $run($record, 'cancel')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
        ];
    }
}
