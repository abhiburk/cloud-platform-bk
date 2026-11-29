<?php

declare(strict_types=1);

namespace App\Filament\Resources\Notifications;

use App\Filament\Resources\Notifications\Pages\ListEmailDeliveries;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Modules\Shared\Domain\Outbox\OutboxStatus;
use Modules\Shared\Infrastructure\Mail\EmailDelivery;
use Modules\Shared\Infrastructure\Outbox\OutboxMessage;
use UnitEnum;

/** Every email sent to customers: status, attempts, last error; failed ones can be sent again (Phase 17). */
final class EmailDeliveryResource extends Resource
{
    protected static ?string $model = EmailDelivery::class;

    protected static ?string $slug = 'email-deliveries';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Email deliveries';

    public static function canViewAny(): bool
    {
        return auth('staff')->user()?->can('notifications.manage') === true;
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
                TextColumn::make('created_at')->label('Queued')->dateTime()->sortable(),
                TextColumn::make('recipient')->searchable(),
                TextColumn::make('subject')->limit(60)->searchable(),
                TextColumn::make('template')->badge()->color('gray'),
                TextColumn::make('status')->badge()->color(static fn (string $state): string => match ($state) {
                    'sent' => 'success', 'queued' => 'info', default => 'danger',
                }),
                TextColumn::make('attempts')->numeric(),
                TextColumn::make('last_error')->placeholder('—')->limit(80)->wrap(),
                TextColumn::make('sent_at')->dateTime()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(['queued' => 'Queued', 'sent' => 'Sent', 'failed' => 'Failed']),
                SelectFilter::make('category')->options(['account' => 'Account', 'orders' => 'Orders', 'lifecycle' => 'Resources', 'usage' => 'Usage', 'support' => 'Support', 'announcements' => 'Announcements', 'billing' => 'Billing (relayed)']),
            ])
            ->recordActions([
                Action::make('retry')->label('Send again')->icon(Heroicon::OutlinedArrowPath)
                    ->visible(static fn (EmailDelivery $record): bool => $record->status === 'failed')
                    ->action(static function (EmailDelivery $record): void {
                        $updated = OutboxMessage::query()->where('topic', 'mail.send')->where('aggregate_id', $record->id)
                            ->update(['status' => OutboxStatus::Pending->value, 'attempts' => 0, 'next_attempt_at' => Date::now(), 'last_error' => null]);
                        $updated > 0
                            ? Notification::make()->title('Queued again')->success()->send()
                            : Notification::make()->title('The message is no longer available to resend')->danger()->send();
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListEmailDeliveries::route('/')];
    }
}
