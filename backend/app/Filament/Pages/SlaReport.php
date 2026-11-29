<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Date;
use Modules\Helpdesk\Application\SlaReport as Report;
use Modules\Shared\Domain\Scalar;
use UnitEnum;

/** SLA reporting: per priority, tickets opened in the period and how many met their targets (Phase 18). */
final class SlaReport extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Support';

    protected static ?string $navigationLabel = 'SLA report';

    protected static ?string $title = 'SLA report';

    protected static ?string $slug = 'sla-report';

    protected static ?int $navigationSort = 30;

    public static function canAccess(): bool
    {
        return auth('staff')->user()?->can('support.view') === true;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        $percent = static fn (int $part, int $of): string => $of === 0 ? '—' : round(100 * $part / $of).'%';

        return $table
            ->records(function (): array {
                $days = Scalar::int(Scalar::map(Scalar::map($this->tableFilters)['period'] ?? null)['days'] ?? 30, 30);
                $rows = [];
                foreach (Report::summary(Date::now()->subDays($days)->toImmutable(), Date::now()->toImmutable()) as $row) {
                    $rows[$row['priority']] = $row;
                }

                return $rows;
            })
            ->columns([
                TextColumn::make('priority')->badge(),
                TextColumn::make('tickets')->numeric(),
                TextColumn::make('with_sla')->label('With SLA')->numeric(),
                TextColumn::make('response')->label('First response met')->state(static fn (array $record): string => $percent(Scalar::int($record['response_met']), Scalar::int($record['with_sla']))),
                TextColumn::make('resolution')->label('Resolution met')->state(static fn (array $record): string => $percent(Scalar::int($record['resolution_met']), Scalar::int($record['with_sla']))),
                TextColumn::make('avg_first_response_minutes')->label('Avg first response')->formatStateUsing(static fn (mixed $state): string => is_numeric($state) ? $state.' min' : '—')->placeholder('—'),
            ])
            ->filters([
                Filter::make('period')->schema([Select::make('days')->label('Opened in the last')->options([7 => '7 days', 30 => '30 days', 90 => '90 days', 365 => '12 months'])->default(30)->selectablePlaceholder(false)]),
            ])
            ->paginated(false);
    }
}
