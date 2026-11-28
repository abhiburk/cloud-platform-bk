<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Shared\Infrastructure\Audit\AuditLog;

/** Operational history of a record: its audit trail (who did what, when), read-only. */
final class HistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'history';

    protected static ?string $title = 'History';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                TextColumn::make('action')->badge()->color('gray'),
                TextColumn::make('actor')->state(static fn (AuditLog $record): string => $record->actor_type === 'system' ? 'System' : class_basename($record->actor_type).($record->actor_id !== null ? ' '.substr($record->actor_id, 0, 8) : '')),
                TextColumn::make('changes')->wrap()->state(static fn (AuditLog $record): string => $record->changes === null ? '—' : (string) json_encode($record->changes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
