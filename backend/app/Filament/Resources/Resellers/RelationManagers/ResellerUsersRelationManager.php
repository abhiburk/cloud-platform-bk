<?php

declare(strict_types=1);

namespace App\Filament\Resources\Resellers\RelationManagers;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Customers\Domain\Models\Reseller;
use Modules\Identity\Application\Authorizer;
use Modules\Identity\Application\PortalUsers;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\Models\ResellerMembership;
use Modules\Identity\Domain\PermissionCatalog;
use Modules\Shared\Domain\Scalar;

/** Portal users working for this reseller and their reseller role (through PortalUsers: audited). */
final class ResellerUsersRelationManager extends RelationManager
{
    protected static string $relationship = 'memberships';

    protected static ?string $title = 'Users';

    public function table(Table $table): Table
    {
        $manage = static fn (): bool => auth('staff')->user()?->can('portal_users.manage') === true && auth('staff')->user()->can('resellers.manage');
        $resellerId = function (): string {
            /** @var Reseller $reseller */
            $reseller = $this->getOwnerRecord();

            return $reseller->id;
        };

        return $table
            ->columns([
                TextColumn::make('portalUser.name')->label('Name'),
                TextColumn::make('portalUser.email')->label('Email'),
                TextColumn::make('role')->badge()->state(static fn (ResellerMembership $record): string => implode(', ', app(Authorizer::class)->portalRoles(PortalUser::query()->findOrFail($record->portal_user_id), $record->reseller_id))),
            ])
            ->headerActions([
                Action::make('grant')->label('Add user')->icon('heroicon-o-user-plus')->visible($manage)->authorize($manage)
                    ->schema([
                        Select::make('portal_user_id')->label('Portal user')->required()->searchable()
                            ->options(static fn (): array => PortalUser::query()->orderBy('name')->get()->mapWithKeys(static fn (PortalUser $u): array => [$u->id => "{$u->name} <{$u->email}>"])->all()),
                        Select::make('role')->options(PermissionCatalog::resellerRoleOptions())->required(),
                    ])
                    ->action(static fn (array $data) => app(PortalUsers::class)->grantReseller(
                        PortalUser::query()->findOrFail(Scalar::string($data['portal_user_id'] ?? null)), $resellerId(), Scalar::string($data['role'] ?? null),
                    )),
            ])
            ->recordActions([
                Action::make('revoke')->label('Remove')->icon('heroicon-o-no-symbol')->color('danger')->requiresConfirmation()->visible($manage)->authorize($manage)
                    ->action(static fn (ResellerMembership $record) => app(PortalUsers::class)->revokeReseller(PortalUser::query()->findOrFail($record->portal_user_id), $record->reseller_id)),
            ]);
    }
}
