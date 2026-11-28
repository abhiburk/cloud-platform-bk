<?php

declare(strict_types=1);

namespace App\Filament\Resources\InventorySyncRuns;

use App\Filament\Resources\InventorySyncRuns\Pages\ListInventorySyncRuns;
use App\Filament\Resources\InventorySyncRuns\Pages\ViewInventorySyncRun;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Modules\Inventory\Domain\Models\InventorySyncRun;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use UnitEnum;

/** History of inventory synchronisations with per-kind results, failures and retries. */
final class InventorySyncRunResource extends Resource
{
    protected static ?string $model = InventorySyncRun::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static string|UnitEnum|null $navigationGroup = 'Infrastructure';

    protected static ?string $navigationLabel = 'Synchronisation runs';

    protected static ?string $modelLabel = 'synchronisation run';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('started_at')->dateTime()->sortable(),
                TextColumn::make('connection')->state(static fn (InventorySyncRun $record): string => self::connectionNames()[$record->connection_id] ?? '—'),
                TextColumn::make('trigger')->badge()->color('gray'),
                TextColumn::make('attempt'),
                TextColumn::make('status')->badge()
                    ->color(static fn (string $state): string => match ($state) {
                        'succeeded' => 'success',
                        'running' => 'info',
                        'partially_failed' => 'warning',
                        default => 'danger',
                    }),
                TextColumn::make('duration')->state(static fn (InventorySyncRun $record): string => $record->finished_at === null ? '—' : ((int) $record->started_at->diffInSeconds($record->finished_at)).' s'),
                TextColumn::make('error')->wrap()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('connection_id')->label('Connection')->options(static fn (): array => self::connectionNames()),
                SelectFilter::make('status')->options(['running' => 'Running', 'succeeded' => 'Succeeded', 'partially_failed' => 'Partially failed', 'failed' => 'Failed']),
            ])
            ->defaultSort('started_at', 'desc')
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('connection')->state(static fn (InventorySyncRun $record): string => self::connectionNames()[$record->connection_id] ?? '—'),
            TextEntry::make('status'),
            TextEntry::make('trigger'),
            TextEntry::make('attempt'),
            TextEntry::make('started_at')->dateTime(),
            TextEntry::make('finished_at')->dateTime()->placeholder('—'),
            TextEntry::make('error')->placeholder('—')->columnSpanFull(),
            RepeatableEntry::make('kinds')->label('Results per kind')->columnSpanFull()->columns(8)
                ->state(static fn (InventorySyncRun $record): array => array_map(
                    static fn (string $kind, array $result): array => ['kind' => $kind, ...$result],
                    array_keys($record->summary),
                    $record->summary,
                ))
                ->schema([
                    TextEntry::make('kind'),
                    TextEntry::make('fetched')->placeholder('—'),
                    TextEntry::make('created')->placeholder('—'),
                    TextEntry::make('updated')->placeholder('—'),
                    TextEntry::make('restored')->placeholder('—'),
                    TextEntry::make('missing')->placeholder('—'),
                    TextEntry::make('removed')->placeholder('—'),
                    TextEntry::make('error')->placeholder('—'),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInventorySyncRuns::route('/'),
            'view' => ViewInventorySyncRun::route('/{record}'),
        ];
    }

    /** @return array<string, string> connection id => name, current tenant only (no static cache: tenants differ per request) */
    private static function connectionNames(): array
    {
        $names = [];
        foreach (ProviderConnection::query()->orderBy('name')->get(['id', 'name']) as $connection) {
            $names[$connection->id] = $connection->name;
        }

        return $names;
    }
}
