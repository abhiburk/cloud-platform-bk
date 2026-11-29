<?php

declare(strict_types=1);

namespace App\Filament\Resources\Customers\RelationManagers;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Orchestration\Application\CustomerQuotas;
use Modules\Orchestration\Domain\Models\CustomerQuota;
use Modules\Shared\Domain\Scalar;

/** Limits per kind of resource (Phase 11); without a limit the customer may order any number. */
final class QuotasRelationManager extends RelationManager
{
    protected static string $relationship = 'quotas';

    protected static ?string $title = 'Quotas';

    public function table(Table $table): Table
    {
        $manage = static fn (): bool => auth('staff')->user()?->can('lifecycle.manage') === true;
        $customerId = fn (): string => Scalar::string($this->getOwnerRecord()->getKey());

        return $table
            ->columns([
                TextColumn::make('category')->badge(),
                TextColumn::make('max_count')->label('Limit'),
                TextColumn::make('used')->state(static fn (CustomerQuota $q): int => collect(app(CustomerQuotas::class)->usage($q->customer_id))->firstWhere('category', $q->category)['used'] ?? 0),
            ])
            ->headerActions([
                Action::make('set')->label('Set quota')->visible($manage)
                    ->schema([
                        Select::make('category')->options(array_combine(CustomerQuotas::CATEGORIES, CustomerQuotas::CATEGORIES))->required(),
                        TextInput::make('max_count')->label('Limit')->integer()->minValue(0)->required(),
                    ])
                    ->action(static fn (array $data) => app(CustomerQuotas::class)->set($customerId(), Scalar::string($data['category'] ?? null), (int) Scalar::string($data['max_count'] ?? 0), auth('staff')->user())),
            ])
            ->recordActions([
                Action::make('remove')->color('danger')->requiresConfirmation()->visible($manage)
                    ->action(static fn (CustomerQuota $record) => app(CustomerQuotas::class)->set($record->customer_id, $record->category, null, auth('staff')->user())),
            ]);
    }
}
