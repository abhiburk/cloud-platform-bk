<?php

declare(strict_types=1);

namespace App\Filament\Resources\Resellers;

use App\Filament\Resources\Resellers\Pages\CreateReseller;
use App\Filament\Resources\Resellers\Pages\EditReseller;
use App\Filament\Resources\Resellers\Pages\ListResellers;
use App\Filament\Resources\Resellers\Pages\ViewReseller;
use App\Filament\Resources\Resellers\RelationManagers\CustomersRelationManager;
use App\Filament\Resources\Resellers\RelationManagers\ResellerUsersRelationManager;
use App\Filament\Support\HistoryRelationManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Customers\Application\Resellers;
use Modules\Customers\Domain\Models\Reseller;
use Modules\Shared\Domain\Scalar;
use UnitEnum;

/** Resellers (one level, Q-03): operational records only — no commissions or margins. */
final class ResellerResource extends Resource
{
    protected static ?string $model = Reseller::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = 'Customers';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(255),
            TextInput::make('email')->email()->maxLength(255),
            TextInput::make('phone')->maxLength(50),
            Textarea::make('notes')->label('Internal notes')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        $manage = static fn (): bool => auth('staff')->user()?->can('resellers.manage') === true;

        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('customers_count')->counts('customers')->label('Customers'),
                TextColumn::make('status')->badge()->color(static fn (string $state): string => $state === Reseller::STATUS_ACTIVE ? 'success' : 'warning'),
                TextColumn::make('email'),
            ])
            ->defaultSort('name')
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                Action::make('suspend')->label('Suspend')->color('warning')->requiresConfirmation()
                    ->modalDescription('The reseller\'s users lose access to its customers. The customers keep working.')
                    ->schema([Textarea::make('reason')->required()])
                    ->visible(static fn (Reseller $record): bool => $manage() && $record->status === Reseller::STATUS_ACTIVE)->authorize($manage)
                    ->action(static fn (Reseller $record, array $data) => app(Resellers::class)->setStatus($record, Reseller::STATUS_SUSPENDED, Scalar::nullableString($data['reason'] ?? null))),
                Action::make('reactivate')->label('Reactivate')->color('success')->requiresConfirmation()
                    ->visible(static fn (Reseller $record): bool => $manage() && $record->status === Reseller::STATUS_SUSPENDED)->authorize($manage)
                    ->action(static fn (Reseller $record) => app(Resellers::class)->setStatus($record, Reseller::STATUS_ACTIVE)),
            ]);
    }

    public static function getRelations(): array
    {
        return [CustomersRelationManager::class, ResellerUsersRelationManager::class, HistoryRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListResellers::route('/'),
            'create' => CreateReseller::route('/create'),
            'view' => ViewReseller::route('/{record}'),
            'edit' => EditReseller::route('/{record}/edit'),
        ];
    }
}
