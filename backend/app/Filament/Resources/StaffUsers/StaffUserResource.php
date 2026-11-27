<?php

declare(strict_types=1);

namespace App\Filament\Resources\StaffUsers;

use App\Filament\Resources\StaffUsers\Pages\CreateStaffUser;
use App\Filament\Resources\StaffUsers\Pages\EditStaffUser;
use App\Filament\Resources\StaffUsers\Pages\ListStaffUsers;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Identity\Application\StaffUsers;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Identity\Domain\PermissionCatalog;
use UnitEnum;

/**
 * Staff of this tenant (StaffUserPolicy: staff.view / staff.manage). Writes go through StaffUsers (audit, last-owner
 * guard, licence user limit). New staff set up their authenticator app at first sign-in.
 */
final class StaffUserResource extends Resource
{
    protected static ?string $model = StaffUser::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Access';

    protected static ?string $navigationLabel = 'Staff';

    protected static ?string $modelLabel = 'staff user';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(255),
            TextInput::make('email')->email()->required()->maxLength(255)->disabledOn('edit'),
            TextInput::make('password')->password()->revealable()->required()->minLength(12)->visibleOn('create')
                ->helperText('Share it securely; they set up an authenticator app at first sign-in.'),
            Select::make('role')->options(PermissionCatalog::staffRoleOptions())->required()->selectablePlaceholder(false),
            Select::make('status')->options([StaffUser::STATUS_ACTIVE => 'Active', StaffUser::STATUS_DISABLED => 'Disabled'])
                ->required()->selectablePlaceholder(false)->visibleOn('edit'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('role')->badge()->state(static fn (StaffUser $record): ?string => app(StaffUsers::class)->role($record)),
                TextColumn::make('status')->badge()->color(static fn (string $state): string => $state === StaffUser::STATUS_ACTIVE ? 'success' : 'gray'),
                TextColumn::make('mfa_enabled_at')->label('MFA')->badge()
                    ->state(static fn (StaffUser $record): string => $record->mfa_enabled_at !== null ? 'Enrolled' : 'Not enrolled')
                    ->color(static fn (string $state): string => $state === 'Enrolled' ? 'success' : 'warning'),
                TextColumn::make('last_login_at')->label('Last sign-in')->dateTime()->placeholder('—'),
            ])
            ->defaultSort('name')
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStaffUsers::route('/'),
            'create' => CreateStaffUser::route('/create'),
            'edit' => EditStaffUser::route('/{record}/edit'),
        ];
    }
}
