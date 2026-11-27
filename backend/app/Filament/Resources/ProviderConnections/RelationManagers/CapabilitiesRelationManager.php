<?php

declare(strict_types=1);

namespace App\Filament\Resources\ProviderConnections\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Domain\Models\ConnectionCapability;

/** What this connection supports, as detected at its last healthy check. */
final class CapabilitiesRelationManager extends RelationManager
{
    protected static string $relationship = 'capabilities';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('capability')->formatStateUsing(static fn (Capability $state): string => $state->label()),
                IconColumn::make('supported')->boolean(),
                TextColumn::make('constraints')->state(static fn (ConnectionCapability $record): string => $record->constraints === [] ? '—' : (string) json_encode($record->constraints)),
                TextColumn::make('detected_at')->since(),
            ])
            ->defaultSort('capability');
    }
}
