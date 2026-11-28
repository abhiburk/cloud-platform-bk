<?php

declare(strict_types=1);

namespace App\Filament\Resources\Customers\RelationManagers;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Customers\Domain\Models\Customer;
use Modules\Identity\Application\Authorizer;
use Modules\Identity\Application\PortalUsers;
use Modules\Identity\Domain\Models\Membership;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\PermissionCatalog;
use Modules\Shared\Domain\Scalar;

/** Portal users with direct access to this customer and their role in it (through PortalUsers: audited). */
final class MembersRelationManager extends RelationManager
{
    protected static string $relationship = 'memberships';

    protected static ?string $title = 'Users';

    public function table(Table $table): Table
    {
        $manage = static fn (): bool => auth('staff')->user()?->can('portal_users.manage') === true;
        $customerId = fn (): string => $this->customer()->id;

        return $table
            ->columns([
                TextColumn::make('portalUser.name')->label('Name'),
                TextColumn::make('portalUser.email')->label('Email'),
                TextColumn::make('role')->badge()->state(static fn (Membership $record): string => implode(', ', app(Authorizer::class)->portalRoles(PortalUser::query()->findOrFail($record->portal_user_id), $record->customer_id))),
                TextColumn::make('created_at')->label('Since')->date(),
            ])
            ->headerActions([
                Action::make('grant')->label('Add user')->icon('heroicon-o-user-plus')->visible($manage)->authorize($manage)
                    ->schema([
                        Select::make('portal_user_id')->label('Portal user')->required()->searchable()
                            ->options(static fn (): array => PortalUser::query()->orderBy('name')->get()->mapWithKeys(static fn (PortalUser $u): array => [$u->id => "{$u->name} <{$u->email}>"])->all()),
                        Select::make('role')->options(PermissionCatalog::portalRoleOptions())->required(),
                    ])
                    ->action(static fn (array $data) => app(PortalUsers::class)->grant(
                        PortalUser::query()->findOrFail(Scalar::string($data['portal_user_id'] ?? null)), $customerId(), Scalar::string($data['role'] ?? null),
                    )),
            ])
            ->recordActions([
                Action::make('role')->label('Change role')->icon('heroicon-o-arrows-up-down')->visible($manage)->authorize($manage)
                    ->schema([Select::make('role')->options(PermissionCatalog::portalRoleOptions())->required()])
                    ->action(static fn (Membership $record, array $data) => app(PortalUsers::class)->grant(PortalUser::query()->findOrFail($record->portal_user_id), $record->customer_id, Scalar::string($data['role'] ?? null))),
                Action::make('revoke')->label('Remove')->icon('heroicon-o-no-symbol')->color('danger')->requiresConfirmation()->visible($manage)->authorize($manage)
                    ->action(static fn (Membership $record) => app(PortalUsers::class)->revoke(PortalUser::query()->findOrFail($record->portal_user_id), $record->customer_id)),
            ]);
    }

    private function customer(): Customer
    {
        /** @var Customer $customer */
        $customer = $this->getOwnerRecord();

        return $customer;
    }
}
