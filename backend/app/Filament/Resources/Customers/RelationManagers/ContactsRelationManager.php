<?php

declare(strict_types=1);

namespace App\Filament\Resources\Customers\RelationManagers;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Customers\Application\Customers;
use Modules\Customers\Domain\Models\Customer;
use Modules\Customers\Domain\Models\CustomerContact;
use Modules\Shared\Domain\Scalar;

/** Operational contacts of the customer (writes through Customers: audited). */
final class ContactsRelationManager extends RelationManager
{
    protected static string $relationship = 'contacts';

    public function table(Table $table): Table
    {
        $manage = static fn (): bool => auth('staff')->user()?->can('customers.manage') === true;
        $fields = [
            TextInput::make('name')->required()->maxLength(255),
            TextInput::make('email')->email()->maxLength(255),
            TextInput::make('phone')->maxLength(50),
            Select::make('role')->options(array_combine(CustomerContact::ROLES, array_map('ucfirst', CustomerContact::ROLES)))->required(),
            Toggle::make('is_primary')->label('Primary contact'),
        ];

        return $table
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('role')->badge()->color('gray'),
                TextColumn::make('email'),
                TextColumn::make('phone'),
                IconColumn::make('is_primary')->label('Primary')->boolean(),
            ])
            ->headerActions([
                Action::make('add')->label('Add contact')->icon('heroicon-o-plus')->visible($manage)->authorize($manage)->schema($fields)
                    ->action(function (array $data): void {
                        /** @var Customer $customer */
                        $customer = $this->getOwnerRecord();
                        app(Customers::class)->addContact($customer, Scalar::map($data));
                    }),
            ])
            ->recordActions([
                Action::make('edit')->label('Edit')->icon('heroicon-o-pencil')->visible($manage)->authorize($manage)->schema($fields)
                    ->fillForm(static fn (CustomerContact $record): array => $record->only(['name', 'email', 'phone', 'role', 'is_primary']))
                    ->action(static fn (CustomerContact $record, array $data) => app(Customers::class)->updateContact($record, Scalar::map($data))),
                Action::make('remove')->label('Remove')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()->visible($manage)->authorize($manage)
                    ->action(static fn (CustomerContact $record) => app(Customers::class)->removeContact($record)),
            ]);
    }
}
