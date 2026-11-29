<?php

declare(strict_types=1);

namespace Modules\Orchestration\Application;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Operations\Contracts\Provisioning\Provisioners;
use Modules\Orchestration\Contracts\OrderStatus;
use Modules\Orchestration\Domain\Models\CustomerQuota;
use Modules\Orchestration\Domain\Models\Order;
use Modules\Shared\Infrastructure\Audit\Audit;

/** Per-customer limits by catalog category (Phase 11). Counts what exists plus what is being ordered. */
final readonly class CustomerQuotas
{
    public const CATEGORIES = ['compute', 'storage', 'network', 'vpc', 'public_ip'];

    public function __construct(private ResourceDirectory $resources, private Provisioners $provisioners, private Audit $audit) {}

    /** Sets (or with null removes) a limit. */
    public function set(string $customerId, string $category, ?int $max, ?Authenticatable $actor): void
    {
        if (! in_array($category, self::CATEGORIES, true) || ($max !== null && ($max < 0 || $max > 100000))) {
            throw ValidationException::withMessages(['max_count' => 'Choose a category and a limit between 0 and 100000.']);
        }
        $max === null
            ? CustomerQuota::query()->where('customer_id', $customerId)->where('category', $category)->delete()
            : CustomerQuota::query()->updateOrCreate(['customer_id' => $customerId, 'category' => $category], ['max_count' => $max]);
        $this->audit->recordFor('customer', $customerId, 'customer.quota_set', ['category' => $category, 'max_count' => $max], $actor);
    }

    /** @return list<array{category: string, limit: int|null, used: int}> */
    public function usage(string $customerId): array
    {
        $limits = CustomerQuota::query()->where('customer_id', $customerId)->pluck('max_count', 'category')->all();

        return array_map(fn (string $category): array => [
            'category' => $category,
            'limit' => isset($limits[$category]) && is_numeric($limits[$category]) ? (int) $limits[$category] : null,
            'used' => $this->used($customerId, $category),
        ], self::CATEGORIES);
    }

    /** Null when the customer may order one more of the category, otherwise the reason. */
    public function refusal(string $customerId, string $category): ?string
    {
        $limit = CustomerQuota::query()->where('customer_id', $customerId)->where('category', $category)->value('max_count');
        if (! is_numeric($limit)) {
            return null;
        }

        return $this->used($customerId, $category) >= (int) $limit
            ? "Your quota of {$limit} for this kind of resource is reached; ask your provider to raise it."
            : null;
    }

    private function used(string $customerId, string $category): int
    {
        $type = $this->provisioners->for($category)?->resourceType();
        $existing = $type === null ? 0 : count(array_filter($this->resources->ownedBy([$customerId], [$type]), static fn ($r): bool => $r->serviceState !== 'terminated'));

        return $existing + Order::query()->where('customer_id', $customerId)->where('category', $category)->whereIn('status', OrderStatus::activeValues())->count();
    }
}
