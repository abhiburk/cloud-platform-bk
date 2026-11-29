<?php

declare(strict_types=1);

namespace App\Filament\Resources\Shared\RelationManagers;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Lifecycle\Application\Schedules;
use Modules\Lifecycle\Domain\Models\Schedule;
use Modules\Shared\Domain\Exceptions\CloudPlatformException;
use Modules\Shared\Domain\Scalar;

/** Scheduled operations of a resource (Phase 11); staff with lifecycle.manage add and remove them. */
final class SchedulesRelationManager extends RelationManager
{
    protected static string $relationship = 'schedules';

    protected static ?string $title = 'Schedules';

    public function table(Table $table): Table
    {
        $staff = static fn (): ?StaffUser => auth('staff')->user() instanceof StaffUser ? auth('staff')->user() : null;
        $manage = static fn (): bool => $staff()?->can('lifecycle.manage') === true;
        $owner = $this->getOwnerRecord();

        return $table
            ->columns([
                TextColumn::make('action')->badge(),
                TextColumn::make('cron')->fontFamily('mono'),
                TextColumn::make('timezone'),
                IconColumn::make('enabled')->boolean(),
                TextColumn::make('next_run_at')->dateTime()->placeholder('—'),
                TextColumn::make('last_status')->badge()->placeholder('—'),
                TextColumn::make('last_message')->wrap()->placeholder('—'),
            ])
            ->headerActions([
                Action::make('add')->label('Add schedule')->visible($manage)
                    ->schema([
                        Select::make('action')->options(array_combine(Schedules::ACTIONS, Schedules::ACTIONS))->required(),
                        TextInput::make('cron')->label('Cron (minute hour day month weekday)')->placeholder('0 20 * * 1-5')->required(),
                        Select::make('timezone')->options(array_combine(timezone_identifiers_list(), timezone_identifiers_list()))->searchable()->default('UTC')->required(),
                    ])
                    ->action(static function (array $data) use ($owner, $staff): void {
                        $resource = app(ResourceDirectory::class)->find(Scalar::string($owner->getKey()));
                        try {
                            if ($resource === null || $staff() === null) {
                                throw new AuthorizationException;
                            }
                            app(Schedules::class)->create($resource, ['action' => Scalar::string($data['action'] ?? null), 'cron' => Scalar::string($data['cron'] ?? null), 'timezone' => Scalar::string($data['timezone'] ?? null)], $staff(), staff: true);
                            Notification::make()->title('Schedule added')->success()->send();
                        } catch (ValidationException $exception) {
                            Notification::make()->title('Not added')->body(collect($exception->errors())->flatten()->implode(' '))->danger()->send();
                        } catch (CloudPlatformException|AuthorizationException $exception) {
                            Notification::make()->title('Not added')->body($exception->getMessage())->danger()->send();
                        }
                    }),
            ])
            ->recordActions([
                Action::make('delete')->color('danger')->requiresConfirmation()->visible($manage)
                    ->action(static fn (Schedule $record) => $staff() === null ? null : app(Schedules::class)->delete($record, $staff(), staff: true)),
            ]);
    }
}
