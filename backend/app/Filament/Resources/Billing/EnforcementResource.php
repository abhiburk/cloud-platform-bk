<?php

declare(strict_types=1);

namespace App\Filament\Resources\Billing;

use App\Filament\Resources\Billing\Pages\ListEnforcements;
use App\Filament\Resources\Billing\Pages\ViewEnforcement;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Customers\Domain\Models\Customer;
use Modules\Inventory\Domain\Models\Resource as InfraResource;
use Modules\Lifecycle\Domain\Models\Enforcement;
use Modules\Lifecycle\Domain\Models\EnforcementTarget;
use Modules\Shared\Domain\Scalar;
use UnitEnum;

/** Billing enforcement directives and what the CMP did about each resource (Phase 15). */
final class EnforcementResource extends Resource
{
    protected static ?string $model = Enforcement::class;

    protected static ?string $slug = 'billing-enforcements';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?string $navigationLabel = 'Enforcement';

    protected static ?string $modelLabel = 'enforcement directive';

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
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Received')->dateTime()->sortable(),
                TextColumn::make('action')->badge()->color(static fn (string $state): string => match ($state) {
                    'terminate' => 'danger', 'suspend' => 'warning', default => 'gray',
                }),
                TextColumn::make('scope'),
                TextColumn::make('customer')->state(static fn (Enforcement $e): string => $e->customer_id === null ? '—' : Scalar::string(Customer::query()->whereKey($e->customer_id)->value('name') ?? '—')),
                TextColumn::make('reason_code')->label('Reason'),
                TextColumn::make('status')->badge()->color(static fn (string $state): string => match ($state) {
                    'completed' => 'success', 'executing' => 'info', 'awaiting_approval', 'cancelled' => 'gray', default => 'danger',
                }),
                IconColumn::make('acknowledged')->boolean()->label('Billing told'),
                TextColumn::make('message')->placeholder('—')->wrap()->limit(160),
            ])
            ->filters([SelectFilter::make('status')->options(['executing' => 'Executing', 'completed' => 'Completed', 'failed' => 'Failed', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled', 'awaiting_approval' => 'Awaiting approval'])])
            ->recordActions([ViewAction::make()])
            ->defaultSort('created_at', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('directive_id')->label('Billing directive')->copyable(),
            TextEntry::make('action'), TextEntry::make('scope'), TextEntry::make('status'), TextEntry::make('remote_status')->label('Status in billing'),
            TextEntry::make('attempt')->label('Billing retry'), TextEntry::make('reason_code'), TextEntry::make('reason_note')->placeholder('—'),
            TextEntry::make('result')->placeholder('—'), TextEntry::make('occurred_at')->dateTime()->placeholder('—'),
            TextEntry::make('message')->columnSpanFull()->placeholder('—'),
            TextEntry::make('ack_error')->label('Acknowledgement problem')->columnSpanFull()->placeholder('—'),
            TextEntry::make('targets')->label('Resources')->columnSpanFull()->listWithLineBreaks()
                ->state(static fn (Enforcement $e): array => $e->targets()->get()->map(static fn (EnforcementTarget $t): string => Scalar::string(InfraResource::query()->whereKey($t->resource_id)->value('name') ?? $t->resource_id)
                    ." — {$t->status}".($t->message ? ": {$t->message}" : ''))->all() ?: ['None']),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListEnforcements::route('/'), 'view' => ViewEnforcement::route('/{record}')];
    }
}
