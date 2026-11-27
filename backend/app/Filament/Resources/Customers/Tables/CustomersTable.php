<?php

declare(strict_types=1);

namespace App\Filament\Resources\Customers\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class CustomersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('status')->badge()->color(static fn (string $state): string => $state === 'active' ? 'success' : 'warning'),
                TextColumn::make('created_at')->label('Added')->date()->sortable(),
            ])
            ->defaultSort('name')
            ->recordActions([EditAction::make()]);
    }
}
