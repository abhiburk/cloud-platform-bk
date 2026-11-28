<?php

declare(strict_types=1);

namespace App\Filament\Resources\Operations;

use App\Filament\Resources\Operations\Pages\ListOperations;
use App\Filament\Resources\Operations\Pages\ViewOperation;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Operations\Contracts\OperationState;
use Modules\Operations\Domain\Models\Operation;
use UnitEnum;

/** Every tracked infrastructure operation with its provider job, outcome and history (ADR-0008). */
final class OperationResource extends Resource
{
    protected static ?string $model = Operation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = 'Compute';

    protected static ?string $navigationLabel = 'Operations';

    public static function canViewAny(): bool
    {
        return auth('staff')->user()?->can('compute.view') === true;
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
                TextColumn::make('created_at')->label('Requested')->dateTime()->sortable(),
                TextColumn::make('type')->badge()->color('gray'),
                TextColumn::make('state')->badge()->color(static fn (OperationState $state): string => match ($state) {
                    OperationState::Succeeded => 'success',
                    OperationState::Failed, OperationState::Cancelled => 'danger',
                    OperationState::Verifying => 'warning',
                    default => 'info',
                }),
                TextColumn::make('requested_by_type')->label('By'),
                TextColumn::make('attempts'),
                TextColumn::make('error_message')->wrap()->placeholder('—')->limit(80),
                TextColumn::make('finished_at')->dateTime()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('state')->options(array_combine(
                    array_map(static fn (OperationState $s): string => $s->value, OperationState::cases()),
                    array_map(static fn (OperationState $s): string => ucfirst(str_replace('_', ' ', $s->value)), OperationState::cases()),
                )),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('type'),
            TextEntry::make('state')->badge(),
            TextEntry::make('provider_job_ref')->label('Provider job')->placeholder('—')->copyable(),
            TextEntry::make('attempts'),
            TextEntry::make('requested_by_type')->label('Requested by'),
            TextEntry::make('correlation_id')->label('Request id')->placeholder('—'),
            TextEntry::make('created_at')->dateTime(),
            TextEntry::make('finished_at')->dateTime()->placeholder('—'),
            TextEntry::make('error_code')->placeholder('—'),
            TextEntry::make('error_message')->placeholder('—')->columnSpanFull(),
            KeyValueEntry::make('request')->state(static fn (Operation $record): array => array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : (string) json_encode($v), $record->request))->columnSpanFull(),
            RepeatableEntry::make('events')->label('History')->columnSpanFull()->columns(3)
                ->schema([TextEntry::make('created_at')->dateTime(), TextEntry::make('state')->badge(), TextEntry::make('message')]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOperations::route('/'),
            'view' => ViewOperation::route('/{record}'),
        ];
    }
}
