<?php

declare(strict_types=1);

namespace Modules\Orchestration\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Customers\Contracts\CustomerRef;
use Modules\Orchestration\Application\CustomerQuotas;

final class QuotaController
{
    /**
     * Get a customer's quotas.
     *
     * Limit (null = unlimited) and current use per kind of resource, counting orders in progress.
     *
     * @response array{data: list<array{category: string, limit: int|null, used: int}>}
     */
    public function index(Request $request, string $customer, CustomerQuotas $quotas): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $user->can('customer.view', new CustomerRef($customer)), 404);

        return new JsonResponse(['data' => $quotas->usage($customer)]);
    }
}
