<?php

declare(strict_types=1);

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Modules\Billing\Contracts\BillingSettingsStore;
use Modules\Catalog\Contracts\Images;
use Modules\Catalog\Contracts\OfferingChoices;
use Modules\Catalog\Domain\Models\Location;
use Modules\Customers\Domain\Models\Customer;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Orchestration\Application\OrderService;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\Shared\Domain\Exceptions\CloudPlatformException;
use Modules\Shared\Domain\Scalar;

/**
 * "Place order for customer": staff order on a customer's behalf (support, migrations). Same checks and billing
 * workflow as the customer's own orders; recorded as placed by the staff member.
 */
final class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    private const CATEGORIES = ['compute', 'storage', 'network', 'vpc', 'public_ip'];

    protected function getHeaderActions(): array
    {
        $is = static fn (string ...$categories): \Closure => static fn (Get $get): bool => in_array(self::categoryOf($get), $categories, true);

        return [
            Action::make('billing_defaults')->label('Billing workflow')->color('gray')
                ->visible(static fn (): bool => auth('staff')->user()?->can('billing.manage') === true)
                ->modalDescription('Default for every offering without its own billing workflow. Until billing is connected (Phase 14), registrations wait as pending.')
                ->fillForm(static fn (): array => app(BillingSettingsStore::class)->current())
                ->schema([
                    Select::make('default_policy')->label('Billing workflow')->required()->live()->options([
                        'none' => 'No billing integration', 'register' => 'Register after provisioning',
                        'preauthorize' => 'Preauthorise, then register', 'existing_subscription' => 'Associate with an existing subscription',
                    ]),
                    Select::make('default_preauthorization_mode')->label('Preauthorisation')->required()
                        ->options(['price_check' => 'Price check', 'credit_check' => 'Credit check']),
                ])
                ->action(static function (array $data): void {
                    /** @var array<string, mixed> $data */
                    app(BillingSettingsStore::class)->save(Scalar::string($data['default_policy'] ?? null), Scalar::string($data['default_preauthorization_mode'] ?? null), auth('staff')->user());
                    Notification::make()->title('Billing workflow saved')->success()->send();
                }),
            Action::make('place')->label('Place order for customer')
                ->visible(static fn (): bool => auth('staff')->user()?->can('orders.manage') === true)
                ->schema([
                    Select::make('customer_id')->label('Customer')->required()->searchable()->live()
                        ->options(static fn (): array => array_map(Scalar::string(...), Customer::query()->where('status', 'active')->orderBy('name')->pluck('name', 'id')->all())),
                    Select::make('location_id')->label('Location')->required()->live()
                        ->options(static fn (): array => array_map(Scalar::string(...), Location::query()->where('status', 'active')->orderBy('name')->pluck('name', 'id')->all())),
                    Select::make('offering_id')->label('Offering')->required()->live()->options(static fn (Get $get): array => self::offerings($get)),
                    TextInput::make('name')->required()->maxLength(63)->regex('/^[A-Za-z0-9][A-Za-z0-9 ._-]*$/'),
                    Select::make('image_id')->label('Image')->required()->visible($is('compute'))->options(static fn (Get $get): array => self::images($get)),
                    Select::make('network_id')->label('Network (optional)')->visible($is('compute'))->options(static fn (Get $get): array => self::owned($get, [ResourceType::Network])),
                    TextInput::make('size_gb')->label('Size (GB, custom-size offerings)')->integer()->minValue(1)->visible($is('storage')),
                    TextInput::make('cidr')->label('CIDR')->placeholder('10.10.0.0/16')->required()->visible($is('vpc')),
                    Select::make('vpc_id')->label('Tier of VPC (optional)')->visible($is('network'))->options(static fn (Get $get): array => self::owned($get, [ResourceType::Vpc])),
                    TextInput::make('gateway')->label('Tier gateway')->visible($is('network')),
                    TextInput::make('netmask')->label('Tier netmask')->visible($is('network')),
                    Select::make('target_id')->label('For network or VPC')->required()->visible($is('public_ip'))
                        ->options(static fn (Get $get): array => self::owned($get, [ResourceType::Network, ResourceType::Vpc])),
                    TextInput::make('subscription_reference')->label('Existing subscription (when the offering uses one)')->maxLength(255),
                ])
                ->action(static function (array $data): void {
                    /** @var array<string, mixed> $data */
                    $staff = auth('staff')->user();
                    $parameters = array_filter(array_intersect_key($data, array_flip(['image_id', 'network_id', 'size_gb', 'cidr', 'vpc_id', 'gateway', 'netmask', 'target_id'])),
                        static fn (mixed $v): bool => $v !== null && $v !== '');
                    if (isset($parameters['size_gb'])) {
                        $parameters['size_gb'] = (int) Scalar::string($parameters['size_gb']);
                    }
                    try {
                        if (! $staff instanceof StaffUser) {
                            throw new AuthorizationException;
                        }
                        app(OrderService::class)->place(Scalar::string($data['customer_id'] ?? null), Scalar::string($data['offering_id'] ?? null), Scalar::string($data['location_id'] ?? null),
                            trim(Scalar::string($data['name'] ?? null)), $parameters, Scalar::nullableString($data['subscription_reference'] ?? null) ?: null, $staff, staff: true);
                        Notification::make()->title('Order placed')->body('It is processed in the background; follow it here.')->success()->send();
                    } catch (CloudPlatformException|AuthorizationException $exception) {
                        Notification::make()->title('Not placed')->body($exception->getMessage())->danger()->send();
                    } catch (ValidationException $exception) {
                        Notification::make()->title('Not placed')->body(collect($exception->errors())->flatten()->implode(' '))->danger()->send();
                    }
                }),
        ];
    }

    private static function location(Get $get): ?Location
    {
        return is_string($get('location_id')) ? Location::query()->find($get('location_id')) : null;
    }

    /** @return array<string, string> */
    private static function offerings(Get $get): array
    {
        $location = self::location($get);
        if ($location === null) {
            return [];
        }
        $options = [];
        foreach (self::CATEGORIES as $category) {
            foreach (app(OfferingChoices::class)->available($category, $location->connection_id, $location->zone_item_id) as $choice) {
                $options[$choice->offeringId] = "{$choice->offeringName} ({$category})";
            }
        }

        return $options;
    }

    private static function categoryOf(Get $get): ?string
    {
        $location = self::location($get);
        $offering = is_string($get('offering_id')) && $location !== null
            ? app(OfferingChoices::class)->find(null, $get('offering_id'), $location->connection_id, $location->zone_item_id) : null;

        return $offering?->category;
    }

    /** @return array<string, string> */
    private static function images(Get $get): array
    {
        $location = self::location($get);
        $options = [];
        foreach ($location === null ? [] : app(Images::class)->available($location->connection_id, $location->zone_item_id) as $image) {
            $options[$image->id] = $image->name;
        }

        return $options;
    }

    /**
     * @param  list<ResourceType>  $types
     * @return array<string, string>
     */
    private static function owned(Get $get, array $types): array
    {
        $location = self::location($get);
        if ($location === null || ! is_string($get('customer_id'))) {
            return [];
        }
        $options = [];
        foreach (app(ResourceDirectory::class)->ownedBy([$get('customer_id')], $types) as $resource) {
            if ($resource->connectionId === $location->connection_id) {
                $options[$resource->id] = $resource->name;
            }
        }

        return $options;
    }
}
