<?php

declare(strict_types=1);

namespace App\Filament\Resources\Resellers\RelationManagers;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Customers\Application\Customers;
use Modules\Customers\Domain\Models\Customer;
use Modules\Customers\Domain\Models\Reseller;
use Modules\Shared\Domain\Scalar;

/** Customers owned by this reseller; assign or release them (through Customers: audited on each customer). */
final class CustomersRelationManager extends RelationManager
{
    protected static string $relationship = 'customers';

    public function table(Table $table): Table
    {
        $manage = static fn (): bool => auth('staff')->user()?->can('resellers.manage') === true;
        $reseller = function (): Reseller {
            /** @var Reseller $reseller */
            $reseller = $this->getOwnerRecord();

            return $reseller;
        };

        return $table
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('reference')->placeholder('—'),
                TextColumn::make('status')->badge(),
            ])
            ->headerActions([
                Action::make('assign')->label('Assign customer')->icon('heroicon-o-plus')->visible($manage)->authorize($manage)
                    ->schema([Select::make('customer_id')->label('Customer')->required()->searchable()
                        ->options(static fn (): array => Customer::query()->where('status', '!=', Customer::STATUS_CLOSED)->orderBy('name')->pluck('name', 'id')->all())
                        ->helperText('A customer of another reseller moves to this one.')])
                    ->action(static fn (array $data) => app(Customers::class)->assignReseller(Customer::query()->findOrFail(Scalar::string($data['customer_id'] ?? null)), $reseller()->id)),
            ])
            ->recordActions([
                Action::make('release')->label('Make direct')->icon('heroicon-o-arrow-uturn-left')->requiresConfirmation()->visible($manage)->authorize($manage)
                    ->action(static fn (Customer $record) => app(Customers::class)->assignReseller($record, null)),
            ]);
    }
}
