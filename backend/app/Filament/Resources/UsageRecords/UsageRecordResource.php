<?php

declare(strict_types=1);

namespace App\Filament\Resources\UsageRecords;

use App\Filament\Resources\UsageRecords\Pages\ListUsageRecords;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\Domain\Models\Resource as InfraResource;
use Modules\ProviderConnections\Contracts\Data\UsageMeter;
use Modules\Shared\Domain\Scalar;
use Modules\Usage\Domain\Models\UsageRawRecord;
use Modules\Usage\Domain\Models\UsageRecord;
use UnitEnum;

/** Normalised usage with versions and delivery readiness; each record opens its provider original (Phase 13). */
final class UsageRecordResource extends Resource
{
    protected static ?string $model = UsageRecord::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static string|UnitEnum|null $navigationGroup = 'Usage';

    protected static ?string $navigationLabel = 'Usage records';

    public static function canViewAny(): bool
    {
        return auth('staff')->user()?->can('inventory.view') === true;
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

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('period_start')->label('Period')->dateTime()->sortable(),
                TextColumn::make('resource')->state(static fn (UsageRecord $r): string => $r->resource_id === null
                    ? "unmatched: {$r->provider_resource_id}" : Scalar::string(InfraResource::query()->whereKey($r->resource_id)->value('name') ?? '—')),
                TextColumn::make('meter')->badge()->color('gray'),
                TextColumn::make('quantity')->numeric(decimalPlaces: 3),
                TextColumn::make('unit'),
                TextColumn::make('version')->state(static fn (UsageRecord $r): string => "v{$r->version} {$r->status}"),
                TextColumn::make('delivery_status')->badge()->color(static fn (string $state): string => match ($state) {
                    'pending' => 'info', 'delivered' => 'success', 'failed' => 'danger', default => 'gray',
                }),
            ])
            ->filters([
                SelectFilter::make('meter')->options(array_combine(array_column(UsageMeter::cases(), 'value'), array_column(UsageMeter::cases(), 'value'))),
                SelectFilter::make('status')->options(['current' => 'Current', 'superseded' => 'Superseded'])->default('current'),
                SelectFilter::make('delivery_status')->options(['pending' => 'Pending', 'held' => 'Held', 'not_billable' => 'Not billable', 'delivered' => 'Delivered', 'failed' => 'Failed']),
            ])
            ->defaultSort('period_start', 'desc')
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('meter'), TextEntry::make('quantity'), TextEntry::make('unit'),
            TextEntry::make('period_start')->dateTime(), TextEntry::make('period_end')->dateTime(),
            TextEntry::make('event_id')->copyable(), TextEntry::make('version'), TextEntry::make('status'), TextEntry::make('delivery_status'),
            TextEntry::make('provider_resource_id')->label('Provider resource id'),
            KeyValueEntry::make('attributes')->state(static fn (UsageRecord $r): array => array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '', $r->attributes))->columnSpanFull(),
            KeyValueEntry::make('original')->label('Provider original')->columnSpanFull()
                ->state(static fn (UsageRecord $r): array => array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : (string) json_encode($v), UsageRawRecord::query()->find($r->raw_record_id)->payload ?? [])),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListUsageRecords::route('/'), 'view' => Pages\ViewUsageRecord::route('/{record}')];
    }
}
