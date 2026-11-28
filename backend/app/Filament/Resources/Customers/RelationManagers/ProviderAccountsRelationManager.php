<?php

declare(strict_types=1);

namespace App\Filament\Resources\Customers\RelationManagers;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Customers\Domain\Models\Customer;
use Modules\Inventory\Application\ProviderAccounts;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\Inventory\Domain\Models\ProviderAccount;
use Modules\ProviderConnections\Contracts\Data\InventoryKind;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Modules\Shared\Domain\Scalar;

/** Which discovered provider account (per connection) belongs to this customer. Mapped explicitly, never guessed. */
final class ProviderAccountsRelationManager extends RelationManager
{
    protected static string $relationship = 'providerAccounts';

    protected static ?string $title = 'Provider accounts';

    public function table(Table $table): Table
    {
        $manage = static fn (): bool => auth('staff')->user()?->can('customers.manage') === true;
        $customerId = fn (): string => $this->customer()->id;
        $connections = static function (): array {
            $names = [];
            foreach (ProviderConnection::query()->get(['id', 'name']) as $connection) {
                $names[$connection->id] = $connection->name;
            }

            return $names;
        };

        return $table
            ->columns([
                TextColumn::make('connection')->state(static fn (ProviderAccount $record): string => $connections()[$record->connection_id] ?? '—'),
                TextColumn::make('account.name')->label('Account'),
                TextColumn::make('external_account_id')->label('Provider account id')->copyable(),
                TextColumn::make('external_domain_id')->label('Provider domain id')->placeholder('—'),
                TextColumn::make('created_at')->label('Mapped')->date(),
            ])
            ->headerActions([
                Action::make('map')->label('Map account')->icon('heroicon-o-link')->visible($manage)->authorize($manage)
                    ->schema([
                        Select::make('inventory_item_id')->label('Discovered account')->required()->searchable()
                            ->helperText('Accounts found by inventory synchronisation and not mapped to any customer yet.')
                            ->options(static fn (): array => InventoryItem::query()
                                ->where('kind', InventoryKind::Account->value)->whereNull('removed_at')
                                ->whereNotIn('id', ProviderAccount::query()->select('inventory_item_id'))
                                ->orderBy('name')->get()
                                ->mapWithKeys(static fn (InventoryItem $item): array => [$item->id => ($connections()[$item->connection_id] ?? '?').' · '.$item->name])
                                ->all()),
                    ])
                    ->action(static fn (array $data) => app(ProviderAccounts::class)->map($customerId(), Scalar::string($data['inventory_item_id'] ?? null))),
            ])
            ->recordActions([
                Action::make('unmap')->label('Unmap')->icon('heroicon-o-link-slash')->color('danger')->requiresConfirmation()->visible($manage)->authorize($manage)
                    ->action(static fn (ProviderAccount $record) => app(ProviderAccounts::class)->unmap($record)),
            ]);
    }

    private function customer(): Customer
    {
        /** @var Customer $customer */
        $customer = $this->getOwnerRecord();

        return $customer;
    }
}
