<?php

declare(strict_types=1);

namespace App\Filament\Resources\Operations;

use App\Filament\Resources\Operations\Pages\ListWebhookDeliveries;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Domain\Scalar;
use Modules\Webhooks\Domain\Models\WebhookDelivery;
use Modules\Webhooks\Domain\Models\WebhookEndpoint;
use UnitEnum;

/** Customer webhook deliveries across customers, for spotting failing endpoints (Phase 20). Payloads are not shown. */
final class WebhookDeliveryResource extends Resource
{
    protected static ?string $model = WebhookDelivery::class;

    protected static ?string $slug = 'webhook-deliveries';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Customer webhooks';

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
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('event_type')->badge()->color('gray'),
                TextColumn::make('endpoint')->state(static fn (WebhookDelivery $d): string => Scalar::string(WebhookEndpoint::query()->whereKey($d->endpoint_id)->value('url') ?? '—'))->limit(50),
                TextColumn::make('status')->badge()->color(static fn (string $state): string => match ($state) {
                    'delivered' => 'success', 'pending' => 'info', default => 'danger',
                }),
                TextColumn::make('attempts')->numeric(),
                TextColumn::make('last_status_code')->label('HTTP')->placeholder('—'),
                TextColumn::make('last_error')->placeholder('—')->wrap()->limit(120),
                TextColumn::make('next_attempt_at')->label('Next try')->since()->placeholder('—'),
            ])
            ->filters([SelectFilter::make('status')->options(['pending' => 'Pending', 'delivered' => 'Delivered', 'failed' => 'Failed'])])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListWebhookDeliveries::route('/')];
    }
}
