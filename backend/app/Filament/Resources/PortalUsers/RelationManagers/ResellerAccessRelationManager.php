<?php

declare(strict_types=1);

namespace App\Filament\Resources\PortalUsers\RelationManagers;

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

/** Resellers this portal user works for (reaching every customer of the reseller with the reseller role). */
final class ResellerAccessRelationManager extends RelationManager
{
    protected static string $relationship = 'resellerMemberships';

    protected static ?string $title = 'Reseller access';

    public function table(Table $table): Table
    {
        $manage = static fn (): bool => auth('staff')->user()?->can('portal_users.manage') === true && auth('staff')->user()->can('resellers.manage');
        $user = function (): PortalUser {
            /** @var PortalUser $user */
            $user = $this->getOwnerRecord();

            return $user;
        };

        return $table
            ->columns([
                TextColumn::make('reseller')->state(static fn (ResellerMembership $record): string => Reseller::query()->find($record->reseller_id)->name ?? '—'),
                TextColumn::make('role')->badge()->state(static fn (ResellerMembership $record): string => implode(', ', app(Authorizer::class)->portalRoles($user(), $record->reseller_id))),
            ])
            ->headerActions([
                Action::make('grant')->label('Grant reseller access')->icon('heroicon-o-plus')->visible($manage)->authorize($manage)
                    ->schema([
                        Select::make('reseller_id')->label('Reseller')->required()->options(static fn (): array => Reseller::query()->orderBy('name')->pluck('name', 'id')->all()),
                        Select::make('role')->options(PermissionCatalog::resellerRoleOptions())->required(),
                    ])
                    ->action(static fn (array $data) => app(PortalUsers::class)->grantReseller($user(), Scalar::string($data['reseller_id'] ?? null), Scalar::string($data['role'] ?? null))),
            ])
            ->recordActions([
                Action::make('revoke')->label('Revoke')->icon('heroicon-o-no-symbol')->color('danger')->requiresConfirmation()->visible($manage)->authorize($manage)
                    ->action(static fn (ResellerMembership $record) => app(PortalUsers::class)->revokeReseller($user(), $record->reseller_id)),
            ]);
    }
}
