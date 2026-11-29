<?php

declare(strict_types=1);

namespace App\Filament\Resources\Helpdesk;

use App\Filament\Resources\Helpdesk\Pages\ListTickets;
use App\Filament\Resources\Helpdesk\Pages\ViewTicket;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Customers\Domain\Models\Customer;
use Modules\Helpdesk\Domain\Models\Department;
use Modules\Helpdesk\Domain\Models\Ticket;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Shared\Domain\Scalar;
use UnitEnum;

/** Support tickets for the provider's team (Phase 18). */
final class TicketResource extends Resource
{
    protected static ?string $model = Ticket::class;

    protected static ?string $slug = 'tickets';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    protected static string|UnitEnum|null $navigationGroup = 'Support';

    protected static ?string $navigationLabel = 'Tickets';

    protected static ?string $recordTitleAttribute = 'subject';

    public static function canViewAny(): bool
    {
        return auth('staff')->user()?->can('support.view') === true;
    }

    public static function canView(Model $record): bool
    {
        return self::canViewAny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Ticket::query()->whereIn('status', ['open', 'awaiting_staff'])->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->label('#')->sortable()->searchable(),
                TextColumn::make('subject')->limit(60)->searchable()->weight('medium'),
                TextColumn::make('customer')->state(static fn (Ticket $t): string => Scalar::string(Customer::query()->whereKey($t->customer_id)->value('name') ?? '—')),
                TextColumn::make('status')->badge()->color(static fn (string $state): string => match ($state) {
                    'open', 'awaiting_staff' => 'warning', 'awaiting_customer' => 'info', 'resolved' => 'success', default => 'gray',
                }),
                TextColumn::make('priority')->badge()->color(static fn (string $state): string => match ($state) {
                    'urgent' => 'danger', 'high' => 'warning', default => 'gray',
                }),
                TextColumn::make('department')->state(static fn (Ticket $t): string => Scalar::string(Department::query()->whereKey($t->department_id)->value('name') ?? '—')),
                TextColumn::make('assignee')->state(static fn (Ticket $t): string => Scalar::string(StaffUser::query()->whereKey($t->assigned_to)->value('name') ?? '—')),
                TextColumn::make('first_response_due_at')->label('Response due')->since()->placeholder('—')
                    ->color(static fn (Ticket $t): ?string => $t->response_breached ? 'danger' : null),
                IconColumn::make('breached')->label('SLA')->state(static fn (Ticket $t): bool => ! $t->response_breached && ! $t->resolution_breached)->boolean(),
                TextColumn::make('last_activity_at')->label('Activity')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->multiple()->options(['open' => 'Open', 'awaiting_staff' => 'Awaiting staff', 'awaiting_customer' => 'Awaiting customer', 'resolved' => 'Resolved', 'closed' => 'Closed'])
                    ->default(['open', 'awaiting_staff', 'awaiting_customer']),
                SelectFilter::make('priority')->options(array_combine(Ticket::PRIORITIES, array_map('ucfirst', Ticket::PRIORITIES))),
                SelectFilter::make('department_id')->label('Department')->options(static fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all()),
                Filter::make('mine')->label('Assigned to me')->query(static fn (Builder $q): Builder => $q->where('assigned_to', auth('staff')->id())),
                Filter::make('breached')->label('SLA missed')->query(static fn (Builder $q): Builder => $q->where(static fn ($w) => $w->where('response_breached', true)->orWhere('resolution_breached', true))),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('last_activity_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListTickets::route('/'), 'view' => ViewTicket::route('/{record}')];
    }
}
