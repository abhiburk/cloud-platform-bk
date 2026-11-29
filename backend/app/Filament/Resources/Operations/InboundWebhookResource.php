<?php

declare(strict_types=1);

namespace App\Filament\Resources\Operations;

use App\Filament\Resources\Operations\Pages\ListInboundWebhooks;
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
use Modules\Billing\Infrastructure\Jobs\ProcessBillingWebhook;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Redactor;
use Modules\Shared\Infrastructure\Audit\Audit;
use Modules\Shared\Infrastructure\Inbox\InboundWebhookEvent;
use UnitEnum;

/** Verified inbound webhooks and their processing (Phase 19). Bodies are not shown (they can contain personal data). */
final class InboundWebhookResource extends Resource
{
    protected static ?string $model = InboundWebhookEvent::class;

    protected static ?string $slug = 'inbound-webhooks';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownTray;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Inbound webhooks';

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
                TextColumn::make('received_at')->dateTime()->sortable(),
                TextColumn::make('source')->badge()->color('gray'),
                TextColumn::make('event_type')->label('Event')->searchable()->description(static fn (InboundWebhookEvent $e): string => $e->event_id),
                TextColumn::make('status')->badge()->color(static fn (string $state): string => match ($state) {
                    'processed' => 'success', 'received' => 'info', default => 'danger',
                }),
                TextColumn::make('attempts')->numeric(),
                TextColumn::make('last_error')->placeholder('—')->wrap()->limit(200)->formatStateUsing(static fn (?string $state): string => Redactor::text($state, 500)),
                TextColumn::make('processed_at')->dateTime()->placeholder('—'),
            ])
            ->filters([SelectFilter::make('status')->options(['received' => 'Received', 'processed' => 'Processed', 'failed' => 'Failed'])])
            ->recordActions([
                Action::make('retry')->label('Process again')->icon(Heroicon::OutlinedArrowPath)
                    ->visible(static fn (InboundWebhookEvent $e): bool => $e->status === 'failed' && $e->source === 'cloudbill' && auth('staff')->user()?->can('ops.manage') === true)
                    ->requiresConfirmation()->modalDescription('Processing is idempotent and ignores outdated versions.')
                    ->action(static function (InboundWebhookEvent $e): void {
                        $e->forceFill(['status' => 'received'])->save();
                        ProcessBillingWebhook::dispatch($e->event_id);
                        app(Audit::class)->record('ops.webhook_retried', null, ['event_id' => $e->event_id, 'type' => $e->event_type], auth('staff')->user());
                        Notification::make()->title('Processing again')->success()->send();
                    }),
            ])
            ->defaultSort('received_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListInboundWebhooks::route('/')];
    }
}
