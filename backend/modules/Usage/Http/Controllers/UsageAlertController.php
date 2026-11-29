<?php

declare(strict_types=1);

namespace Modules\Usage\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Customers\Contracts\CustomerRef;
use Modules\ProviderConnections\Contracts\Data\UsageMeter;
use Modules\Usage\Domain\Models\UsageAlert;

/** A customer's usage alerts: anyone who sees the customer may read them; `customer.update` changes them. */
final class UsageAlertController
{
    /**
     * List usage alerts.
     *
     * @response array{data: list<array{id: string, meter: string, unit: string, threshold: string, last_alerted_period: string|null}>}
     */
    public function index(Request $request, string $customer): JsonResponse
    {
        self::authorize($request, $customer, 'customer.view');

        return new JsonResponse(['data' => array_values(UsageAlert::query()->where('customer_id', $customer)->orderBy('meter')->get()
            ->map(static fn (UsageAlert $a): array => self::present($a))->all())]);
    }

    /** Set the monthly alert threshold for a meter (creates or replaces it). */
    public function store(Request $request, string $customer): JsonResponse
    {
        self::authorize($request, $customer, 'customer.update');
        $data = $request->validate([
            'meter' => ['required', Rule::in(array_column(UsageMeter::cases(), 'value'))],
            'threshold' => ['required', 'string', 'regex:/^\d{1,18}(\.\d{1,9})?$/'],
        ]);
        $alert = UsageAlert::query()->updateOrCreate(['customer_id' => $customer, 'meter' => $request->string('meter')->toString()],
            ['threshold' => $request->string('threshold')->toString(), 'last_alerted_period' => null]);
        unset($data);

        return new JsonResponse(['data' => self::present($alert)], 201);
    }

    /** Remove a usage alert. */
    public function destroy(Request $request, string $customer, string $alert): JsonResponse
    {
        self::authorize($request, $customer, 'customer.update');
        abort_if(UsageAlert::query()->where('customer_id', $customer)->whereKey($alert)->delete() === 0, 404);

        return new JsonResponse(null, 204);
    }

    /** @return array{id: string, meter: string, unit: string, threshold: string, last_alerted_period: string|null} */
    private static function present(UsageAlert $a): array
    {
        $threshold = str_contains($a->threshold, '.') ? rtrim(rtrim($a->threshold, '0'), '.') : $a->threshold;

        return ['id' => $a->id, 'meter' => $a->meter, 'unit' => UsageMeter::tryFrom($a->meter)?->unit() ?? '', 'threshold' => $threshold, 'last_alerted_period' => $a->last_alerted_period];
    }

    private static function authorize(Request $request, string $customer, string $permission): void
    {
        $user = $request->user();
        $ref = new CustomerRef($customer);
        abort_unless($user !== null && $user->can('customer.view', $ref), 404);
        abort_unless($user->can($permission, $ref), 403);
    }
}
