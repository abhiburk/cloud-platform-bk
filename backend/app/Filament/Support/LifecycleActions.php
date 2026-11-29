<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Domain\Models\Resource as InfraResource;
use Modules\Lifecycle\Application\LifecycleService;
use Modules\Lifecycle\Contracts\LifecycleTransition;
use Modules\Shared\Domain\Exceptions\CloudPlatformException;
use Modules\Shared\Domain\Scalar;

/**
 * Provider Admin lifecycle buttons (Phase 11). A button shows only when the transition is valid for the resource;
 * terminate asks for the resource's name and a reason and can be scheduled; everything is requested, then completed
 * only when the provider confirms.
 */
final class LifecycleActions
{
    /** @return list<Action> */
    public static function for(): array
    {
        return [
            ...array_map(self::transition(...), LifecycleTransition::cases()),
            Action::make('protection')
                ->label(static fn (InfraResource $record): string => $record->termination_protection ? 'Turn off delete protection' : 'Turn on delete protection')
                ->icon('heroicon-o-shield-check')->requiresConfirmation()
                ->visible(static fn (): bool => self::staff()?->can('lifecycle.manage') === true)
                ->action(static function (InfraResource $record): void {
                    $resources = app(ResourceDirectory::class);
                    $resources->setTerminationProtection($record->id, ! $record->termination_protection);
                    $resources->recordEvent($record->id, $record->termination_protection ? 'protection_disabled' : 'protection_enabled', null, null, 'staff: '.self::staff()?->name);
                    Notification::make()->title('Delete protection updated')->success()->send();
                }),
        ];
    }

    /** @return list<BulkAction> */
    public static function bulk(): array
    {
        return array_map(static fn (LifecycleTransition $t): BulkAction => BulkAction::make("bulk_{$t->value}")
            ->label(ucfirst($t->value).' selected')->requiresConfirmation()
            ->schema([Textarea::make('reason')->required()->maxLength(1000)])
            ->visible(static fn (): bool => self::staff()?->can('lifecycle.manage') === true)
            ->action(static function (Collection $records, array $data) use ($t): void {
                $done = 0;
                $skipped = [];
                foreach ($records as $record) {
                    /** @var InfraResource $record */
                    try {
                        app(LifecycleService::class)->request($record->id, $t, 'staff', self::staff(), Scalar::string($data['reason'] ?? null));
                        $done++;
                    } catch (CloudPlatformException|ValidationException $exception) {
                        $skipped[] = "{$record->name}: {$exception->getMessage()}";
                    }
                }
                Notification::make()->title("{$done} requested".($skipped ? ', '.count($skipped).' skipped' : ''))
                    ->body(implode("\n", array_slice($skipped, 0, 5)))->{$skipped ? 'warning' : 'success'}()->send();
            }), [LifecycleTransition::Suspend, LifecycleTransition::Restore]);
    }

    private static function transition(LifecycleTransition $transition): Action
    {
        $terminate = $transition === LifecycleTransition::Terminate;

        return Action::make("lifecycle_{$transition->value}")
            ->label(ucfirst($transition->value))
            ->color($terminate ? 'danger' : 'gray')
            ->requiresConfirmation()
            ->modalDescription(match ($transition) {
                LifecycleTransition::Suspend => 'Machines are powered off and the customer can no longer change the resource until it is restored.',
                LifecycleTransition::Restore => 'The customer can use the resource again; machines that were running are started.',
                LifecycleTransition::Terminate => 'Removes the resource from the provider. Machines are destroyed (recoverable for a while where the provider supports it); volumes and IPs are deleted.',
                LifecycleTransition::Activate => 'The CMP starts managing this resource for its customer.',
                LifecycleTransition::Deactivate => 'The CMP stops managing this resource; nothing changes on the provider.',
            })
            ->visible(static function (InfraResource $record) use ($transition): bool {
                $summary = app(ResourceDirectory::class)->find($record->id);

                return self::staff()?->can('lifecycle.manage') === true && $summary !== null && $transition->problem($summary) === null;
            })
            ->schema(array_values(array_filter([
                $terminate ? TextInput::make('confirmation')->label('Type the resource name to confirm')->required() : null,
                Textarea::make('reason')->label('Reason (kept in the audit log)')->required($terminate || $transition === LifecycleTransition::Suspend)->maxLength(1000),
                $terminate || $transition === LifecycleTransition::Suspend ? DateTimePicker::make('scheduled_for')->label('Run later (optional)')->minDate(now())->seconds(false) : null,
            ])))
            ->action(static function (InfraResource $record, array $data) use ($transition): void {
                try {
                    $request = app(LifecycleService::class)->request(
                        $record->id, $transition, 'staff', self::staff(),
                        Scalar::nullableString($data['reason'] ?? null), Scalar::nullableString($data['confirmation'] ?? null),
                        isset($data['scheduled_for']) && is_string($data['scheduled_for']) && $data['scheduled_for'] !== '' ? new \DateTimeImmutable($data['scheduled_for']) : null,
                    );
                    Notification::make()->title(ucfirst($transition->value).": {$request->status}")->success()->send();
                } catch (CloudPlatformException $exception) {
                    Notification::make()->title('Not requested')->body($exception->getMessage())->danger()->send();
                } catch (ValidationException $exception) {
                    Notification::make()->title('Not requested')->body(collect($exception->errors())->flatten()->implode(' '))->danger()->send();
                }
            });
    }

    private static function staff(): ?StaffUser
    {
        $user = auth('staff')->user();

        return $user instanceof StaffUser ? $user : null;
    }
}
