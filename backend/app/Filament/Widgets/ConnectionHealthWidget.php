<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Resources\ProviderConnections\ProviderConnectionResource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Modules\Shared\Domain\Redactor;
use Modules\Shared\Domain\Scalar;

/** Every provider connection on its own: health, last check, last inventory sync and usage collection. */
final class ConnectionHealthWidget extends TableWidget
{
    protected static ?int $sort = 3;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = '60s';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth('staff')->user()?->can('ops.view') === true;
    }

    public function table(Table $table): Table
    {
        $last = static fn (string $table, string $connectionId): ?object => DB::table($table)->where('connection_id', $connectionId)->orderByDesc('started_at')->first(['status', 'started_at', 'error']);

        return $table
            ->heading('Provider connections')
            ->query(ProviderConnection::query()->orderBy('name'))
            ->columns([
                TextColumn::make('name')->weight('medium')->url(static fn (ProviderConnection $c): ?string => ProviderConnectionResource::canEdit($c) ? ProviderConnectionResource::getUrl('edit', ['record' => $c]) : null),
                TextColumn::make('status')->badge()->color(static fn (ProviderConnection $c): string => match ($c->status->value) {
                    'active' => 'success', 'degraded' => 'warning', 'disabled', 'pending' => 'gray', default => 'danger',
                }),
                TextColumn::make('status_message')->label('Problem')->placeholder('—')->wrap()->limit(120)
                    ->formatStateUsing(static fn (?string $state): string => Redactor::text($state, 300)),
                TextColumn::make('last_checked_at')->label('Checked')->since()->placeholder('never'),
                TextColumn::make('last_healthy_at')->label('Last healthy')->since()->placeholder('never'),
                TextColumn::make('sync')->label('Last inventory sync')->state(static function (ProviderConnection $c) use ($last): string {
                    $run = $last('inventory_sync_runs', $c->id);

                    return $run === null ? 'never' : Scalar::string($run->status ?? null).' · '.Date::parse(Scalar::string($run->started_at ?? null))->diffForHumans();
                }),
                TextColumn::make('usage')->label('Last usage collection')->state(static function (ProviderConnection $c) use ($last): string {
                    $run = $last('usage_collection_runs', $c->id);

                    return $run === null ? '—' : Scalar::string($run->status ?? null).' · '.Date::parse(Scalar::string($run->started_at ?? null))->diffForHumans();
                }),
            ])
            ->paginated(false);
    }
}
