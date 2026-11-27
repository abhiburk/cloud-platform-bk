<?php

declare(strict_types=1);

namespace App\Filament\Resources\PortalUsers\RelationManagers;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Customers\Domain\Models\Customer;
use Modules\Identity\Application\Authorizer;
use Modules\Identity\Application\PortalUsers;
use Modules\Identity\Domain\Models\Membership;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\PermissionCatalog;
use Modules\Shared\Domain\Scalar;

/** The customers a portal user can access, with their role in each (grant / change / revoke via PortalUsers). */
final class MembershipsRelationManager extends RelationManager
{
    protected static string $relationship = 'memberships';

    protected static ?string $title = 'Customer access';

    public function table(Table $table): Table
    {
        $user = fn (): PortalUser => $this->portalUser();
        $canManage = fn (): bool => auth('staff')->user()?->can('portal_users.manage') === true;

        return $table
            ->columns([
                TextColumn::make('customer')->state(static fn (Membership $record): string => Customer::query()->find($record->customer_id)->name ?? '—'),
                TextColumn::make('role')->badge()->state(static fn (Membership $record): string => implode(', ', app(Authorizer::class)->portalRoles($user(), $record->customer_id))),
                TextColumn::make('created_at')->label('Since')->date(),
            ])
            ->headerActions([
                Action::make('grant')->label('Grant access')->icon('heroicon-o-plus')->visible($canManage)->authorize($canManage)
                    ->schema([
                        Select::make('customer_id')->label('Customer')->required()->searchable()
                            ->options(static fn (): array => Customer::query()->orderBy('name')->pluck('name', 'id')->all()),
                        Select::make('role')->options(PermissionCatalog::portalRoleOptions())->required(),
                    ])
                    ->action(static fn (array $data) => app(PortalUsers::class)->grant($user(), Scalar::string($data['customer_id'] ?? null), Scalar::string($data['role'] ?? null))),
            ])
            ->recordActions([
                Action::make('role')->label('Change role')->icon('heroicon-o-arrows-up-down')->visible($canManage)->authorize($canManage)
                    ->schema([Select::make('role')->options(PermissionCatalog::portalRoleOptions())->required()])
                    ->action(static fn (Model $record, array $data) => app(PortalUsers::class)->grant($user(), Scalar::string($record->getAttribute('customer_id')), Scalar::string($data['role'] ?? null))),
                Action::make('revoke')->label('Revoke')->icon('heroicon-o-no-symbol')->color('danger')->requiresConfirmation()->visible($canManage)->authorize($canManage)
                    ->action(static fn (Model $record) => app(PortalUsers::class)->revoke($user(), Scalar::string($record->getAttribute('customer_id')))),
            ]);
    }

    private function portalUser(): PortalUser
    {
        /** @var PortalUser $owner */
        $owner = $this->getOwnerRecord();

        return $owner;
    }
}
