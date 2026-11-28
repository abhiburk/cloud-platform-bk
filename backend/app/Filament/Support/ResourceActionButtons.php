<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\OfferingChoice;
use Modules\Catalog\Contracts\OfferingChoices;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\Inventory\Domain\Models\Resource as InfraResource;
use Modules\Operations\Contracts\ResourceAction;
use Modules\Operations\Contracts\ResourceActions;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\Shared\Domain\Exceptions\CloudPlatformException;

/**
 * Provider Admin buttons for the registered actions of a resource type. A button shows only when the resource
 * supports the action now (capability, state, connection) and the staff member may run it.
 */
final class ResourceActionButtons
{
    private const CONFIRM = ['stop', 'reboot', 'destroy', 'delete', 'release', 'restore', 'detach', 'remove'];

    /** @return list<Action> */
    public static function for(?ResourceType $type = null): array
    {
        $registry = app(ResourceActions::class);
        $buttons = [];
        $seen = [];
        foreach ($type === null ? $registry->types() : [$type] as $resourceType) {
            foreach ($registry->actionsFor($resourceType) as $action) {
                if (isset($seen[$action->name()])) {
                    continue; // one button per name; it acts on whichever type the row is
                }
                $seen[$action->name()] = true;
                $buttons[] = self::button($action);
            }
        }

        return $buttons;
    }

    private static function button(ResourceAction $definition): Action
    {
        $name = $definition->name();

        return Action::make('act_'.$name)
            ->label(ucfirst(str_replace('_', ' ', $name)))
            ->color(in_array($name, ['destroy', 'delete', 'release'], true) ? 'danger' : 'gray')
            ->requiresConfirmation(in_array($name, self::CONFIRM, true))
            ->visible(static function (InfraResource $record) use ($name): bool {
                $summary = app(ResourceDirectory::class)->find($record->id);
                $staff = auth('staff')->user();

                return $summary !== null && $staff instanceof StaffUser && in_array($name, app(ResourceActions::class)->available($summary, $staff, staff: true), true);
            })
            ->schema(static fn (InfraResource $record): array => self::fields($record, $name))
            ->action(static function (InfraResource $record, array $data) use ($name): void {
                /** @var array<string, mixed> $data */
                $summary = app(ResourceDirectory::class)->find($record->id);
                $staff = auth('staff')->user();
                try {
                    if ($summary === null || ! $staff instanceof StaffUser) {
                        throw new AuthorizationException;
                    }
                    app(ResourceActions::class)->request($summary, $name, array_filter($data, static fn (mixed $v): bool => $v !== null && $v !== ''), $staff, staff: true);
                    Notification::make()->title(ucfirst(str_replace('_', ' ', $name)).' requested')->body('Follow it under Operations.')->success()->send();
                } catch (CloudPlatformException|ValidationException|AuthorizationException $exception) {
                    Notification::make()->title('Not requested')->body($exception->getMessage())->danger()->send();
                }
            });
    }

    /** @return list<Field> */
    private static function fields(InfraResource $record, string $name): array
    {
        $summary = app(ResourceDirectory::class)->find($record->id);
        if ($summary === null) {
            return [];
        }

        return match ($record->type->value.'.'.$name) {
            'compute.instance.stop' => [Toggle::make('force')->label('Force stop (like pulling the power)')],
            'compute.instance.resize' => [Select::make('offering_id')->label('New size')->required()->options(self::offerings('compute', $summary))],
            'storage.volume.resize' => [TextInput::make('size_gb')->label('New size (GB)')->integer()->required()->minValue((is_numeric($summary->attributes['size_gb'] ?? null) ? (int) $summary->attributes['size_gb'] : 0) + 1)],
            'storage.volume.attach' => [Select::make('instance_id')->label('Virtual machine')->required()->options(self::siblings($summary, ResourceType::ComputeInstance))],
            'storage.volume.snapshot' => [TextInput::make('name')->maxLength(100)],
            'compute.instance.add_nic' => [Select::make('network_id')->label('Network')->required()->options(self::siblings($summary, ResourceType::Network))],
            'network.public_ip.add_firewall_rule' => [
                Select::make('protocol')->options(['tcp' => 'TCP', 'udp' => 'UDP', 'icmp' => 'ICMP'])->required(),
                TextInput::make('start_port')->integer()->minValue(1)->maxValue(65535),
                TextInput::make('end_port')->integer()->minValue(1)->maxValue(65535),
                TagsInput::make('source_cidrs')->label('Allowed sources (CIDR)')->placeholder('0.0.0.0/0'),
            ],
            default => [],
        };
    }

    /** @return array<string, string> */
    private static function offerings(string $category, ResourceSummary $resource): array
    {
        $options = [];
        foreach (app(OfferingChoices::class)->available($category, $resource->connectionId, $resource->zoneItemId) as $choice) {
            /** @var OfferingChoice $choice */
            $options[$choice->offeringId] = $choice->cpuCores !== null ? "{$choice->offeringName} ({$choice->cpuCores} vCPU, {$choice->memoryMb} MB)" : $choice->offeringName;
        }

        return $options;
    }

    /** @return array<string, string> same customer's resources of a type on the same connection */
    private static function siblings(ResourceSummary $resource, ResourceType $type): array
    {
        $options = [];
        foreach (app(ResourceDirectory::class)->ownedBy($resource->customerId === null ? [] : [$resource->customerId], [$type]) as $other) {
            if ($other->connectionId === $resource->connectionId) {
                $options[$other->id] = $other->name;
            }
        }

        return $options;
    }
}
