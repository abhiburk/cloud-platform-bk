<?php

declare(strict_types=1);

namespace App\Filament\Resources\Billing;

use App\Filament\Resources\Billing\Pages\ListBillingReconciliations;
use App\Filament\Resources\Billing\Pages\ViewBillingReconciliation;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Billing\Domain\Models\BillingReconciliation;
use UnitEnum;

/** Daily inventory comparisons with billing; billing reports differences and changes nothing (Phase 14). */
final class BillingReconciliationResource extends Resource
{
    protected static ?string $model = BillingReconciliation::class;

    protected static ?string $slug = 'billing-reconciliations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?string $navigationLabel = 'Reconciliations';

    public static function canViewAny(): bool
    {
        return auth('staff')->user()?->can('billing.manage') === true;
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
        return $table->columns([
            TextColumn::make('as_of')->dateTime()->sortable(),
            TextColumn::make('status')->badge()->color(static fn (string $state): string => $state === 'succeeded' ? 'success' : 'danger'),
            TextColumn::make('resource_count')->label('Resources')->numeric(),
            TextColumn::make('differences')->state(static fn (BillingReconciliation $r): int => count($r->discrepancies)),
            TextColumn::make('error')->placeholder('—')->wrap(),
        ])->defaultSort('as_of', 'desc')->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('as_of')->dateTime(), TextEntry::make('status'), TextEntry::make('resource_count'), TextEntry::make('sync_key'),
            KeyValueEntry::make('summary')->state(static fn (BillingReconciliation $r): array => array_map('strval', $r->summary))->columnSpanFull(),
            TextEntry::make('discrepancies')->label('Differences billing found')->columnSpanFull()->listWithLineBreaks()
                ->state(static fn (BillingReconciliation $r): array => array_map(static fn (array $d): string => (string) json_encode($d, JSON_UNESCAPED_SLASHES), $r->discrepancies) ?: ['None']),
            TextEntry::make('error')->placeholder('—'),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListBillingReconciliations::route('/'), 'view' => ViewBillingReconciliation::route('/{record}')];
    }
}
