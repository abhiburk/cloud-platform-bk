<?php

declare(strict_types=1);

namespace App\Filament\Resources\PortalUsers;

use App\Filament\Resources\PortalUsers\Pages\CreatePortalUser;
use App\Filament\Resources\PortalUsers\Pages\EditPortalUser;
use App\Filament\Resources\PortalUsers\Pages\ListPortalUsers;
use App\Filament\Resources\PortalUsers\RelationManagers\MembershipsRelationManager;
use App\Filament\Resources\PortalUsers\RelationManagers\ResellerAccessRelationManager;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Identity\Domain\Models\PortalUser;
use UnitEnum;

/**
 * Customer Portal users of this tenant and the customers they may access (PortalUserPolicy: portal_users.*).
 * Writes go through PortalUsers (audit, licence user limit, membership + role kept in sync).
 */
final class PortalUserResource extends Resource
{
    protected static ?string $model = PortalUser::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Access';

    protected static ?string $navigationLabel = 'Portal users';

    protected static ?string $modelLabel = 'portal user';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(255),
            TextInput::make('email')->email()->required()->maxLength(255)->disabledOn('edit'),
            TextInput::make('password')->password()->revealable()->required()->minLength(12)->visibleOn('create'),
            Select::make('status')->options([PortalUser::STATUS_ACTIVE => 'Active', PortalUser::STATUS_DISABLED => 'Disabled'])
                ->required()->selectablePlaceholder(false)->visibleOn('edit')
                ->helperText('Disabling also revokes the user\'s API tokens.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('memberships_count')->counts('memberships')->label('Customers'),
                TextColumn::make('status')->badge()->color(static fn (string $state): string => $state === PortalUser::STATUS_ACTIVE ? 'success' : 'gray'),
                TextColumn::make('last_login_at')->label('Last sign-in')->dateTime()->placeholder('—'),
            ])
            ->defaultSort('name')
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [MembershipsRelationManager::class, ResellerAccessRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPortalUsers::route('/'),
            'create' => CreatePortalUser::route('/create'),
            'edit' => EditPortalUser::route('/{record}/edit'),
        ];
    }
}
