<?php

declare(strict_types=1);

namespace Modules\Usage\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Modules\Customers\Contracts\CustomerRef;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Shared\Domain\Scalar;
use Modules\Usage\Domain\Models\UsageRecord;

/**
 * Technical usage for customers (Phase 13): quantities per meter and day in canonical units. Never money — prices and
 * charges come from billing.
 */
final class UsageController
{
    /**
     * Get a resource's usage.
     *
     * Daily totals per meter between `from` and `to` (dates, at most 92 days; default the last 30 days). Current
     * versions only (corrections replace earlier figures).
     *
     * @response array{data: array{resource_id: string, from: string, to: string, meters: list<array{meter: string, unit: string, total: string, days: list<array{day: string, quantity: string}>}>}}
     */
    public function resource(Request $request, string $resource, ResourceDirectory $resources): JsonResponse
    {
        $item = $resources->find($resource);
        $user = $request->user();
        abort_unless($item !== null && $item->customerId !== null && $user !== null && $user->can('customer.view', new CustomerRef($item->customerId)), 404);
        [$from, $to] = self::period($request);

        $rows = UsageRecord::query()->where('resource_id', $item->id)->where('status', 'current')
            ->where('period_start', '>=', $from)->where('period_start', '<', $to->addDay())
            ->selectRaw("meter, unit, date_trunc('day', period_start AT TIME ZONE 'UTC')::date AS day, SUM(quantity) AS quantity")
            ->groupBy('meter', 'unit', 'day')->orderBy('meter')->orderBy('day')->toBase()->get();

        $meters = [];
        foreach ($rows as $row) {
            $meter = Scalar::string($row->meter);
            $meters[$meter] ??= ['meter' => $meter, 'unit' => Scalar::string($row->unit), 'total' => '0', 'days' => []];
            $quantity = self::clean(Scalar::decimal($row->quantity));
            $meters[$meter]['days'][] = ['day' => Scalar::string($row->day), 'quantity' => $quantity];
            $meters[$meter]['total'] = self::clean(bcadd(Scalar::decimal($meters[$meter]['total']), Scalar::decimal($quantity), 9));
        }

        return new JsonResponse(['data' => ['resource_id' => $item->id, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'meters' => array_values($meters)]]);
    }

    /**
     * Get a customer's usage summary.
     *
     * Totals per meter over all the customer's resources between `from` and `to` (default: this calendar month so
     * far). Technical quantities only; charges come from billing.
     *
     * @response array{data: array{customer_id: string, from: string, to: string, meters: list<array{meter: string, unit: string, total: string, resources: int}>}}
     */
    public function customer(Request $request, string $customer): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $user->can('customer.view', new CustomerRef($customer)), 404);
        if (! $request->filled('from') && ! $request->filled('to')) {
            $request->merge(['from' => Date::now()->utc()->startOfMonth()->toDateString(), 'to' => Date::now()->utc()->toDateString()]);
        }
        [$from, $to] = self::period($request);

        $rows = UsageRecord::query()->where('customer_id', $customer)->where('status', 'current')
            ->where('period_start', '>=', $from)->where('period_start', '<', $to->addDay())
            ->selectRaw('meter, unit, SUM(quantity) AS total, COUNT(DISTINCT resource_id) AS resources')
            ->groupBy('meter', 'unit')->orderBy('meter')->toBase()->get();

        return new JsonResponse(['data' => ['customer_id' => $customer, 'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'meters' => array_values($rows->map(static fn (object $r): array => ['meter' => Scalar::string($r->meter ?? null), 'unit' => Scalar::string($r->unit ?? null),
                'total' => self::clean(Scalar::decimal($r->total ?? null)), 'resources' => Scalar::int($r->resources ?? 0)])->all())]]);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private static function period(Request $request): array
    {
        $request->validate(['from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $to = $request->filled('to') ? Date::parse($request->string('to')->toString())->utc()->startOfDay()->toImmutable() : Date::now()->utc()->startOfDay()->toImmutable();
        $from = $request->filled('from') ? Date::parse($request->string('from')->toString())->utc()->startOfDay()->toImmutable() : $to->subDays(29);
        abort_if($from->diffInDays($to) > 92, 422, 'Choose at most 92 days.');

        return [$from, $to];
    }

    private static function clean(string $decimal): string
    {
        return str_contains($decimal, '.') ? rtrim(rtrim($decimal, '0'), '.') : $decimal;
    }
}
