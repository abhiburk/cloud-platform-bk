<?php

declare(strict_types=1);

namespace Modules\Catalog\Application;

use Modules\Catalog\Domain\Models\Location;
use Modules\Catalog\Domain\Models\TechnicalOffering;
use Modules\Catalog\Domain\OfferingCategory;
use Modules\Inventory\Contracts\InventoryLookup;
use Modules\ProviderConnections\Contracts\ConnectionDirectory;
use Modules\ProviderConnections\Contracts\Data\InventoryKind;

/**
 * Checks that an offering can really be provisioned at a location (Phase 7), against the location's connection:
 * location active, connection enabled and supporting the category's capability, zone present, provider item of the
 * right kind on that connection and present, and its specification matching the offering.
 */
final readonly class OfferingValidator
{
    public function __construct(private ConnectionDirectory $connections, private InventoryLookup $inventory) {}

    /** @return list<string> problems; empty = valid */
    public function validate(TechnicalOffering $offering, Location $location, ?string $providerItemId): array
    {
        $errors = [];
        $category = $offering->category;

        if ($location->status !== 'active') {
            $errors[] = "Location \"{$location->name}\" is inactive.";
        }

        $connection = $this->connections->find($location->connection_id);
        if ($connection === null || $connection->status === 'disabled') {
            return [...$errors, 'The location\'s provider connection is missing or disabled.'];
        }
        if (! $this->connections->supports($connection->id, $category->capability())) {
            $errors[] = "Connection \"{$connection->name}\" does not support {$category->capability()->value}.";
        }

        $zone = $this->inventory->find($location->zone_item_id);
        if ($zone === null || ! $zone->usable()) {
            $errors[] = "Zone of location \"{$location->name}\" is unavailable or no longer exists on the provider.";
        }

        $kind = $category->providerKind();
        if ($kind === null) {
            return $providerItemId === null ? $errors : [...$errors, 'This kind of offering does not use a provider item.'];
        }

        $item = $providerItemId === null ? null : $this->inventory->find($providerItemId);
        if ($item === null) {
            return [...$errors, "Choose the provider's {$kind->label()} that realises this offering."];
        }
        if ($item->connectionId !== $location->connection_id) {
            return [...$errors, 'The provider item belongs to a different connection than the location.'];
        }
        if ($item->kind !== $kind) {
            return [...$errors, "The provider item is a {$item->kind->label()}, not a {$kind->label()}."];
        }
        if (! $item->usable()) {
            $errors[] = "{$kind->label()} \"{$item->name}\" is unavailable or no longer exists on the provider.";
        }
        if ($item->zoneId !== null && $item->zoneId !== $location->zone_item_id) {
            $errors[] = "{$kind->label()} \"{$item->name}\" is limited to another zone.";
        }

        return [...$errors, ...$this->specification($offering, $category, $item->name, $item->attributes)];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    private function specification(TechnicalOffering $offering, OfferingCategory $category, string $itemName, array $attributes): array
    {
        $customizable = ($attributes['customizable'] ?? false) === true;
        $mismatch = static fn (string $what, mixed $provider, ?int $offered): string => "Provider item \"{$itemName}\" has {$what} ".(is_scalar($provider) ? $provider : 'unknown').', the offering '.($offered ?? 'none').'.';

        return match ($category) {
            OfferingCategory::Compute => $customizable ? [] : array_values(array_filter([
                ($attributes['cpu_cores'] ?? null) !== $offering->cpu_cores ? $mismatch('CPU cores', $attributes['cpu_cores'] ?? null, $offering->cpu_cores) : null,
                ($attributes['memory_mb'] ?? null) !== $offering->memory_mb ? $mismatch('memory (MB)', $attributes['memory_mb'] ?? null, $offering->memory_mb) : null,
            ])),
            OfferingCategory::Storage => $customizable || ($attributes['size_gb'] ?? null) === $offering->volume_size_gb
                ? [] : [$mismatch('size (GB)', $attributes['size_gb'] ?? null, $offering->volume_size_gb)],
            OfferingCategory::Vpc => ($attributes['for_vpc'] ?? false) === true ? [] : ["Network offering \"{$itemName}\" is not for VPCs."],
            OfferingCategory::Network => ($attributes['for_vpc'] ?? false) === true ? ["Network offering \"{$itemName}\" is for VPCs only."] : [],
            OfferingCategory::PublicIp => [],
        };
    }

    /** Kinds staff may choose as provider items for a category (for forms). */
    public static function providerKind(OfferingCategory $category): ?InventoryKind
    {
        return $category->providerKind();
    }
}
