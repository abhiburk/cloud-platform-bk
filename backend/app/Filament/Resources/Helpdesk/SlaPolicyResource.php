<?php

declare(strict_types=1);

namespace App\Filament\Resources\Helpdesk;

use App\Filament\Resources\Helpdesk\Pages\ManageSlaPolicys;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Helpdesk\Domain\Models\Department;
use Modules\Helpdesk\Domain\Models\SlaPolicy;
use Modules\Shared\Domain\Scalar;
use UnitEnum;

final class SlaPolicyResource extends Resource
{
    protected static ?string $model = SlaPolicy::class;

    protected static ?string $slug = 'support-sla';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Support';

    protected static ?string $navigationLabel = 'SLA policies';

    protected static ?int $navigationSort = 12;

    public static function canViewAny(): bool
    {
        return auth('staff')->user()?->can('support.settings') === true;
    }

    public static function canCreate(): bool
    {
        return self::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return self::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return self::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(100),
            Select::make('department_id')->label('Department')->placeholder('Any department')->options(static fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all()),
            Select::make('priority')->required()->options(['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent']),
            TextInput::make('first_response_minutes')->label('First response within (minutes)')->numeric()->minValue(1)->required(),
            TextInput::make('resolution_minutes')->label('Resolution within (minutes)')->numeric()->minValue(1)->required(),
            Toggle::make('business_hours')->label('Count business hours only')->default(true),
            Toggle::make('escalate_priority')->label('Raise priority when a target is missed')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name'),
            TextColumn::make('department')->state(static fn (SlaPolicy $p): string => Scalar::string(Department::query()->whereKey($p->department_id)->value('name') ?? 'Any')),
            TextColumn::make('priority')->badge(),
            TextColumn::make('first_response_minutes')->label('Response (min)'),
            TextColumn::make('resolution_minutes')->label('Resolution (min)'),
            IconColumn::make('business_hours')->boolean(),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSlaPolicys::route('/')];
    }
}
