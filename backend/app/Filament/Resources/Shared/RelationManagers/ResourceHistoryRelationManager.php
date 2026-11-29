<?php

declare(strict_types=1);

namespace App\Filament\Resources\Shared\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** A resource's history: observed provider changes, lifecycle steps, drift, schedule runs (Phase 11). */
final class ResourceHistoryRelationManager extends RelationManager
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
                TextColumn::make('kind')->badge()->color('gray'),
                TextColumn::make('from_state')->label('From')->placeholder('—'),
                TextColumn::make('to_state')->label('To')->placeholder('—'),
                TextColumn::make('actor')->placeholder('—'),
                TextColumn::make('message')->wrap()->placeholder('—'),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
