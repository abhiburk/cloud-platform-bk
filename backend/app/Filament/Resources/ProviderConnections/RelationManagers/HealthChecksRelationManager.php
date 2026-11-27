<?php

declare(strict_types=1);

namespace App\Filament\Resources\ProviderConnections\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Recent health checks of this connection (30 days kept). */
final class HealthChecksRelationManager extends RelationManager
{
    protected static string $relationship = 'healthChecks';

    protected static ?string $title = 'Health history';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('checked_at')->dateTime()->sortable(),
                TextColumn::make('outcome')->badge()->color(static fn (string $state): string => $state === 'ok' ? 'success' : 'danger'),
                TextColumn::make('latency_ms')->label('Latency')->suffix(' ms'),
                TextColumn::make('provider_version')->label('Version')->placeholder('—'),
                TextColumn::make('message')->wrap()->placeholder('—'),
            ])
            ->defaultSort('checked_at', 'desc');
    }
}
