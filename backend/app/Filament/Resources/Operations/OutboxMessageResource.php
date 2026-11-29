<?php

declare(strict_types=1);

namespace App\Filament\Resources\Operations;

use App\Filament\Resources\Operations\Pages\ListOutboxMessages;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Outbox\OutboxStatus;
use Modules\Shared\Domain\Redactor;
use Modules\Shared\Infrastructure\Audit\Audit;
use Modules\Shared\Infrastructure\Outbox\OutboxMessage;
use UnitEnum;

/**
 * Outgoing messages (to billing, mail, …) with their delivery state (Phase 19). Payloads are never shown (they can
 * contain encrypted one-time links); every handler is idempotent, so a failed message may be sent again.
 */
final class OutboxMessageResource extends Resource
{
    protected static ?string $model = OutboxMessage::class;

    protected static ?string $slug = 'outbox-messages';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperAirplane;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Outbox';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('tenant_id', app(TenantContext::class)->tenantId());
    }

    public static function canViewAny(): bool
    {
        return auth('staff')->user()?->can('ops.view') === true;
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

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Recorded')->dateTime()->sortable(),
                TextColumn::make('topic')->badge()->color('gray')->searchable(),
                TextColumn::make('aggregate_type')->label('About')->description(static fn (OutboxMessage $m): string => $m->aggregate_id),
                TextColumn::make('status')->badge()->color(static fn (OutboxMessage $m): string => match ($m->status) {
                    OutboxStatus::Delivered => 'success', OutboxStatus::Pending => 'info', default => 'danger',
                }),
                TextColumn::make('attempts')->numeric(),
                TextColumn::make('next_attempt_at')->label('Next try')->since()->placeholder('—'),
                TextColumn::make('last_error')->label('Last error')->placeholder('—')->wrap()->limit(200)->formatStateUsing(static fn (?string $state): string => Redactor::text($state, 500)),
            ])
            ->filters([SelectFilter::make('status')->options(['pending' => 'Pending', 'delivered' => 'Delivered', 'failed' => 'Failed'])->default('failed')])
            ->recordActions([
                Action::make('retry')->label('Send again')->icon(Heroicon::OutlinedArrowPath)
                    ->visible(static fn (OutboxMessage $m): bool => $m->status === OutboxStatus::Failed && auth('staff')->user()?->can('ops.manage') === true)
                    ->requiresConfirmation()->modalDescription('Delivery is idempotent: the receiver ignores a message it already processed.')
                    ->action(static function (OutboxMessage $m): void {
                        $m->forceFill(['status' => OutboxStatus::Pending, 'attempts' => 0, 'next_attempt_at' => Date::now(), 'last_error' => null])->save();
                        app(Audit::class)->record('ops.outbox_retried', $m, ['topic' => $m->topic], auth('staff')->user());
                        Notification::make()->title('Queued again')->success()->send();
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListOutboxMessages::route('/')];
    }
}
