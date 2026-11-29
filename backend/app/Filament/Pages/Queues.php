<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Support\Operations\OperationalOverview;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Artisan;
use Modules\Shared\Domain\Redactor;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;
use UnitEnum;

/**
 * Queue health and failed jobs (Phase 19). Retrying is offered only for jobs designed to be repeated safely (they
 * re-read state before acting); others can only be discarded after the cause is understood. Payloads are never shown.
 */
final class Queues extends Page implements HasTable
{
    use InteractsWithTable;

    /** Jobs that re-check state before acting, so a retry never does something twice. */
    public const SAFE_TO_RETRY = [
        'Modules\\Lifecycle\\Infrastructure\\Jobs\\ProcessEnforcementDirective',
        'Modules\\ProviderConnections\\Infrastructure\\Jobs\\CheckConnectionHealth',
        'Modules\\Usage\\Infrastructure\\Jobs\\CollectConnectionUsage',
        'Modules\\Shared\\Infrastructure\\Outbox\\DeliverOutboxMessage',
        'Modules\\Operations\\Infrastructure\\Jobs\\AdvanceOperation',
        'Modules\\Inventory\\Infrastructure\\Jobs\\SyncConnectionInventory',
        'Modules\\Orchestration\\Infrastructure\\Jobs\\AdvanceOrder',
        'Modules\\Billing\\Infrastructure\\Jobs\\ProcessBillingWebhook',
    ];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Queues and jobs';

    protected static ?string $title = 'Queues and failed jobs';

    protected static ?string $slug = 'queues';

    public static function canAccess(): bool
    {
        return auth('staff')->user()?->can('ops.view') === true;
    }

    public function content(Schema $schema): Schema
    {
        $overview = app(OperationalOverview::class);
        $m = $overview->maintenance();
        $sizes = implode(' · ', array_map(static fn (array $q): string => "{$q['queue']}: ".($q['size'] ?? '?'), $overview->queues()));
        $outbox = $overview->oldestPendingOutboxMinutes();

        return $schema->components([
            Section::make('Queues')->schema([
                Text::make("Workers (Horizon): {$m['horizon']}. Waiting jobs — {$sizes}."),
                Text::make($outbox === null ? 'Outbox: nothing waiting.' : "Outbox: oldest waiting message is {$outbox} minute(s) old.".($outbox > 15 ? ' Deliveries are falling behind.' : '')),
                Text::make('Live worker details: /horizon'),
            ]),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Failed jobs')
            ->records(static function (): array {
                $rows = [];
                foreach (app(OperationalOverview::class)->failedJobs() as $job) {
                    $payload = json_decode($job->payload, true);
                    $class = Scalar::string(is_array($payload) ? ($payload['displayName'] ?? '') : '');
                    $rows[$job->uuid] = ['uuid' => $job->uuid, 'job' => class_basename($class), 'class' => $class, 'queue' => $job->queue, 'failed_at' => $job->failed_at,
                        'error' => Redactor::text(strtok($job->exception, "\n") ?: '', 400), 'safe' => in_array($class, self::SAFE_TO_RETRY, true)];
                }

                return $rows;
            })
            ->columns([
                TextColumn::make('failed_at')->label('Failed')->dateTime(),
                TextColumn::make('job')->weight('medium')->description(static fn (array $record): string => Scalar::string($record['queue'])),
                TextColumn::make('error')->wrap()->limit(220),
                IconColumn::make('safe')->label('Safe to retry')->boolean(),
            ])
            ->recordActions([
                Action::make('retry')->label('Retry')->icon(Heroicon::OutlinedArrowPath)
                    ->visible(static fn (array $record): bool => (bool) $record['safe'] && auth('staff')->user()?->can('ops.manage') === true)
                    ->requiresConfirmation()->modalDescription('The job runs again; it checks the current state first, so nothing is done twice.')
                    ->action(static fn (array $record) => self::run('queue:retry', Scalar::string($record['uuid']), 'Job queued again', Scalar::string($record['class']))),
                Action::make('forget')->label('Discard')->icon(Heroicon::OutlinedTrash)->color('danger')
                    ->visible(static fn (): bool => auth('staff')->user()?->can('ops.manage') === true)
                    ->requiresConfirmation()->modalDescription('Removes the failed job from this list. Do this once the cause is understood; the work it was doing is not done.')
                    ->action(static fn (array $record) => self::run('queue:forget', Scalar::string($record['uuid']), 'Failed job discarded', Scalar::string($record['class']))),
            ])
            ->emptyStateHeading('No failed jobs')
            ->paginated(false);
    }

    private static function run(string $command, string $uuid, string $done, string $class): void
    {
        $visible = array_map(static fn (object $j): string => $j->uuid, app(OperationalOverview::class)->failedJobs());
        abort_unless(in_array($uuid, $visible, true), 404);              // only jobs this tenant may see
        if ($command === 'queue:retry' && ! in_array($class, self::SAFE_TO_RETRY, true)) {
            abort(403);
        }
        Artisan::call($command, $command === 'queue:retry' ? ['id' => [$uuid]] : ['id' => $uuid]);
        app(Audit::class)->record("ops.{$command}", null, ['job' => $class, 'uuid' => $uuid], auth('staff')->user());
        Notification::make()->title($done)->success()->send();
    }
}
