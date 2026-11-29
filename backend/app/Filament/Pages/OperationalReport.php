<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Support\Operations\OperationalOverview;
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
use Modules\Shared\Domain\Scalar;
use UnitEnum;

/** Operational figures per area over a period: provisioning, operations, inventory, usage, billing, support, email. */
final class OperationalReport extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Reports';

    protected static ?string $title = 'Operational report';

    protected static ?string $slug = 'operational-report';

    public static function canAccess(): bool
    {
        return auth('staff')->user()?->can('ops.view') === true;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (): array {
                $days = Scalar::int(Scalar::map(Scalar::map($this->tableFilters)['period'] ?? null)['days'] ?? 30, 30);
                $rows = [];
                foreach (app(OperationalOverview::class)->report(Date::now()->subDays($days)->toImmutable(), Date::now()->toImmutable()) as $i => $row) {
                    $rows["r{$i}"] = $row;
                }

                return $rows;
            })
            ->columns([
                TextColumn::make('area')->badge()->color('gray'),
                TextColumn::make('metric'),
                TextColumn::make('value')->weight('medium'),
            ])
            ->filters([
                Filter::make('period')->schema([Select::make('days')->label('Last')->options([1 => '24 hours', 7 => '7 days', 30 => '30 days', 90 => '90 days'])->default(30)->selectablePlaceholder(false)]),
            ])
            ->paginated(false);
    }
}
