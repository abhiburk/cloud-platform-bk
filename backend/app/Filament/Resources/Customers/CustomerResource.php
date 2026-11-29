<?php

declare(strict_types=1);

namespace App\Filament\Resources\Customers;

use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Customers\RelationManagers\ContactsRelationManager;
use App\Filament\Resources\Customers\RelationManagers\MembersRelationManager;
use App\Filament\Resources\Customers\RelationManagers\ProviderAccountsRelationManager;
use App\Filament\Resources\Customers\RelationManagers\QuotasRelationManager;
use App\Filament\Support\HistoryRelationManager;
use App\Filament\Support\OnboardingActions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Modules\Customers\Application\Customers;
use Modules\Customers\Domain\Models\Customer;
use Modules\Customers\Domain\Models\Reseller;
use Modules\Shared\Domain\Scalar;
use UnitEnum;

/**
 * Operational customers (CustomerPolicy). Writes go through Customers (audit = the customer's history).
 * Billing profiles live in CloudBill and are linked in Phase 14; nothing financial is edited here.
 */
final class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Customers';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Profile')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(255),
                Select::make('type')->options(['company' => 'Company', 'individual' => 'Individual'])->default('company')->required()->selectablePlaceholder(false),
                TextInput::make('legal_name')->maxLength(255),
                TextInput::make('reference')->label('Customer reference')->maxLength(50)->helperText('Your own reference. Not a CloudBill id.'),
                TextInput::make('email')->email()->maxLength(255),
                TextInput::make('phone')->maxLength(50),
                TextInput::make('country_code')->label('Country (ISO code)')->length(2),
                TextInput::make('website')->url()->maxLength(255),
                Textarea::make('notes')->label('Internal notes')->helperText('Never shown to the customer.')->columnSpanFull(),
            ]),
            Section::make('Ownership')->schema([
                Select::make('reseller_id')->label('Reseller')->placeholder('Direct customer (no reseller)')
                    ->options(static fn (): array => Reseller::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->visible(static fn (): bool => auth('staff')->user()?->can('resellers.view') === true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $manage = static fn (): bool => auth('staff')->user()?->can('customers.manage') === true;

        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->description(static fn (Customer $record): ?string => $record->reference),
                TextColumn::make('reseller.name')->label('Reseller')->placeholder('Direct'),
                TextColumn::make('status')->badge()->color(static fn (string $state): string => match ($state) {
                    Customer::STATUS_ACTIVE => 'success',
                    Customer::STATUS_SUSPENDED => 'warning',
                    Customer::STATUS_PENDING => 'info',
                    default => 'gray',
                }),
                TextColumn::make('email')->toggleable(),
                TextColumn::make('created_at')->label('Added')->date()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['pending' => 'Onboarding', 'active' => 'Active', 'suspended' => 'Suspended', 'closed' => 'Closed']),
                SelectFilter::make('reseller_id')->label('Reseller')->relationship('reseller', 'name'),
            ])
            ->defaultSort('name')
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                OnboardingActions::complete(),
                self::statusAction('suspend', 'Suspend', Customer::STATUS_SUSPENDED, 'warning', [Customer::STATUS_ACTIVE, Customer::STATUS_PENDING], $manage),
                self::statusAction('reactivate', 'Reactivate', Customer::STATUS_ACTIVE, 'success', [Customer::STATUS_SUSPENDED], $manage),
                self::statusAction('close', 'Close', Customer::STATUS_CLOSED, 'danger', [Customer::STATUS_ACTIVE, Customer::STATUS_SUSPENDED, Customer::STATUS_PENDING], $manage),
            ]);
    }

    public static function getRelations(): array
    {
        return [ContactsRelationManager::class, MembersRelationManager::class, ProviderAccountsRelationManager::class, QuotasRelationManager::class, HistoryRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'create' => CreateCustomer::route('/create'),
            'view' => ViewCustomer::route('/{record}'),
            'edit' => EditCustomer::route('/{record}/edit'),
        ];
    }

    /** @param  list<string>  $from */
    private static function statusAction(string $name, string $label, string $to, string $color, array $from, \Closure $manage): Action
    {
        $action = Action::make($name)->label($label)->color($color)->requiresConfirmation()
            ->visible(static fn (Customer $record): bool => $manage() && in_array($record->status, $from, true))
            ->authorize($manage)
            ->action(static fn (Customer $record, array $data) => app(Customers::class)->setStatus($record, $to, Scalar::nullableString($data['reason'] ?? null)));

        return $to === Customer::STATUS_ACTIVE
            ? $action
            : $action->schema([Textarea::make('reason')->required()->helperText($to === Customer::STATUS_CLOSED ? 'Closing is final: the customer loses portal access.' : 'Suspended customers can only view.')]);
    }
}
