<?php

declare(strict_types=1);

namespace App\Filament\Resources\CloudResources\Pages;

use App\Filament\Resources\CloudResources\CloudResourceResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\OfferingChoices;
use Modules\Catalog\Domain\Models\Location;
use Modules\Customers\Domain\Models\Customer;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Networking\Application\NetworkProvisioning;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\Shared\Domain\Exceptions\CloudPlatformException;
use Modules\Shared\Domain\Scalar;
use Modules\Storage\Application\StorageProvisioning;

/**
 * Staff-only creation of billable resources (Phase 9; customer self-service with orders in Phase 10). Each form picks
 * the customer, a catalog location and a published offering valid there; the resource is created in the customer's
 * mapped provider account and appears here once the provider reports it.
 */
final class ListCloudResources extends ListRecords
{
    protected static string $resource = CloudResourceResource::class;

    protected function getHeaderActions(): array
    {
        $staff = static fn (): ?StaffUser => auth('staff')->user() instanceof StaffUser ? auth('staff')->user() : null;

        return [
            self::create('create_volume', 'Create volume', 'storage.manage', 'storage', [
                TextInput::make('name')->required()->maxLength(100),
                TextInput::make('size_gb')->label('Size (GB, custom-size offerings only)')->integer()->minValue(1),
            ], static fn (array $d, StaffUser $s) => app(StorageProvisioning::class)->createVolume(
                Scalar::string($d['customer_id'] ?? null), self::connectionOf($d['location_id']), self::zoneOf($d['location_id']), Scalar::string($d['offering_id'] ?? null), Scalar::string($d['name'] ?? null), is_numeric($d['size_gb'] ?? null) ? (int) $d['size_gb'] : null, $s,
            ), $staff),
            self::create('create_vpc', 'Create VPC', 'network.manage', 'vpc', [
                TextInput::make('name')->required()->maxLength(100),
                TextInput::make('cidr')->label('CIDR')->required()->placeholder('10.10.0.0/16'),
            ], static fn (array $d, StaffUser $s) => app(NetworkProvisioning::class)->createVpc(
                Scalar::string($d['customer_id'] ?? null), self::connectionOf($d['location_id']), self::zoneOf($d['location_id']), Scalar::string($d['offering_id'] ?? null), Scalar::string($d['name'] ?? null), Scalar::string($d['cidr'] ?? null), $s,
            ), $staff),
            self::create('create_network', 'Create network', 'network.manage', 'network', [
                TextInput::make('name')->required()->maxLength(100),
                Select::make('vpc_id')->label('VPC tier of (optional)')->options(static fn (Get $get): array => self::owned($get, ResourceType::Vpc)),
                TextInput::make('gateway')->label('Tier gateway')->placeholder('10.10.1.1'),
                TextInput::make('netmask')->label('Tier netmask')->placeholder('255.255.255.0'),
            ], static fn (array $d, StaffUser $s) => app(NetworkProvisioning::class)->createNetwork(
                Scalar::string($d['customer_id'] ?? null), self::connectionOf($d['location_id']), self::zoneOf($d['location_id']), Scalar::string($d['offering_id'] ?? null), Scalar::string($d['name'] ?? null),
                Scalar::nullableString($d['vpc_id'] ?? null), Scalar::nullableString($d['gateway'] ?? null), Scalar::nullableString($d['netmask'] ?? null), $s,
            ), $staff, offeringCategory: static fn (Get $get): string => filled($get('vpc_id')) ? 'vpc' : 'network'),
            self::create('allocate_ip', 'Allocate public IP', 'network.manage', 'public_ip', [
                Select::make('target_id')->label('For network or VPC')->required()->options(static fn (Get $get): array => [
                    ...self::owned($get, ResourceType::Network), ...self::owned($get, ResourceType::Vpc),
                ]),
            ], static fn (array $d, StaffUser $s) => app(NetworkProvisioning::class)->allocatePublicIp(
                Scalar::string($d['customer_id'] ?? null), self::connectionOf($d['location_id']), self::zoneOf($d['location_id']), Scalar::string($d['offering_id'] ?? null), Scalar::string($d['target_id'] ?? null), $s,
            ), $staff),
        ];
    }

    /**
     * @param  list<Field>  $fields
     * @param  \Closure(array<string, mixed>, StaffUser): mixed  $run
     * @param  \Closure(): ?StaffUser  $staff
     * @param  (\Closure(Get): string)|null  $offeringCategory
     */
    private static function create(string $name, string $label, string $permission, string $category, array $fields, \Closure $run, \Closure $staff, ?\Closure $offeringCategory = null): Action
    {
        return Action::make($name)->label($label)
            ->visible(static fn (): bool => $staff()?->can($permission) === true)
            ->schema([
                Select::make('customer_id')->label('Customer')->required()->searchable()->live()
                    ->options(static fn (): array => array_map(Scalar::string(...), Customer::query()->where('status', 'active')->orderBy('name')->pluck('name', 'id')->all())),
                Select::make('location_id')->label('Location')->required()->live()
                    ->options(static fn (): array => array_map(Scalar::string(...), Location::query()->where('status', 'active')->orderBy('name')->pluck('name', 'id')->all())),
                Select::make('offering_id')->label('Offering')->required()
                    ->options(static function (Get $get) use ($category, $offeringCategory): array {
                        $location = is_string($get('location_id')) ? Location::query()->find($get('location_id')) : null;
                        if ($location === null) {
                            return [];
                        }
                        $options = [];
                        foreach (app(OfferingChoices::class)->available($offeringCategory === null ? $category : $offeringCategory($get), $location->connection_id, $location->zone_item_id) as $choice) {
                            $options[$choice->offeringId] = $choice->offeringName.($choice->sizeGb !== null ? " ({$choice->sizeGb} GB)" : '');
                        }

                        return $options;
                    }),
                ...$fields,
            ])
            ->action(static function (array $data) use ($run, $staff, $label): void {
                /** @var array<string, mixed> $data */
                try {
                    $user = $staff() ?? throw new AuthorizationException;
                    $run($data, $user);
                    Notification::make()->title("{$label} requested")->body('It appears in the list once the provider reports it; follow it under Operations.')->success()->send();
                } catch (CloudPlatformException|AuthorizationException $exception) {
                    Notification::make()->title('Not requested')->body($exception->getMessage())->danger()->send();
                } catch (ValidationException $exception) {
                    Notification::make()->title('Not requested')->body(collect($exception->errors())->flatten()->implode(' '))->danger()->send();
                }
            });
    }

    private static function connectionOf(mixed $locationId): string
    {
        return Location::query()->findOrFail(Scalar::string($locationId))->connection_id;
    }

    private static function zoneOf(mixed $locationId): string
    {
        return Location::query()->findOrFail(Scalar::string($locationId))->zone_item_id;
    }

    /** @return array<string, string> the chosen customer's resources of a type on the chosen location's connection */
    private static function owned(Get $get, ResourceType $type): array
    {
        $location = is_string($get('location_id')) ? Location::query()->find($get('location_id')) : null;
        if ($location === null || ! is_string($get('customer_id'))) {
            return [];
        }
        $options = [];
        foreach (app(ResourceDirectory::class)->ownedBy([$get('customer_id')], [$type]) as $resource) {
            if ($resource->connectionId === $location->connection_id) {
                $options[$resource->id] = $resource->name;
            }
        }

        return $options;
    }
}
