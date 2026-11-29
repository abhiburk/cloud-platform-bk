<?php

declare(strict_types=1);

namespace App\Filament\Resources\Billing;

use App\Filament\Resources\Billing\Pages\ListBillingUsageDeliveries;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Billing\Domain\Models\BillingUsageDelivery;
use UnitEnum;

/** Usage batches sent to billing, with per-event rejections (Phase 14). */
final class BillingUsageDeliveryResource extends Resource
{
    protected static ?string $model = BillingUsageDelivery::class;

    protected static ?string $slug = 'billing-usage-deliveries';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperAirplane;

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?string $navigationLabel = 'Usage deliveries';

    public static function canViewAny(): bool
    {
        return auth('staff')->user()?->can('billing.manage') === true;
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
        return $table->columns([
            TextColumn::make('created_at')->label('Sent')->dateTime()->sortable(),
            TextColumn::make('status')->badge()->color(static fn (string $state): string => $state === 'delivered' ? 'success' : 'danger'),
            TextColumn::make('events')->numeric(),
            TextColumn::make('accepted')->numeric(),
            TextColumn::make('duplicate')->numeric(),
            TextColumn::make('rejected')->numeric(),
            TextColumn::make('problems')->state(static fn (BillingUsageDelivery $d): string => $d->error ?? (implode('; ', array_unique($d->errors)) ?: '—'))->wrap()->limit(200),
        ])->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListBillingUsageDeliveries::route('/')];
    }
}
