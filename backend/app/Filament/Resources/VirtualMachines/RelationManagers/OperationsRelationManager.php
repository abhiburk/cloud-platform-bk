<?php

declare(strict_types=1);

namespace App\Filament\Resources\VirtualMachines\RelationManagers;

use App\Filament\Resources\Operations\OperationResource;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Modules\Operations\Domain\Models\Operation;

/** The machine's operations, newest first. */
final class OperationsRelationManager extends RelationManager
{
    protected static string $relationship = 'operations';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return OperationResource::table($table)
            ->recordActions([Action::make('open')->url(static fn (Operation $record): string => OperationResource::getUrl('view', ['record' => $record]))]);
    }
}
