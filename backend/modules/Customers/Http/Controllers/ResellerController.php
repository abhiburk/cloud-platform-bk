<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Customers\Application\AccessibleCustomers;
use Modules\Customers\Domain\Models\Reseller;
use Modules\Customers\Http\Resources\ResellerResource;

/** Resellers the signed-in portal user works for. Their customers are listed by GET /customers. */
final class ResellerController
{
    /**
     * List my resellers.
     */
    public function index(Request $request, AccessibleCustomers $accessible): AnonymousResourceCollection
    {
        $user = $request->user();
        abort_if($user === null, 401);

        return ResellerResource::collection(Reseller::query()->whereIn('id', $accessible->resellerIds($user))->orderBy('name')->get());
    }

    /**
     * Get a reseller.
     */
    public function show(Request $request, string $reseller, AccessibleCustomers $accessible): ResellerResource
    {
        $user = $request->user();
        abort_if($user === null, 401);

        $model = in_array($reseller, $accessible->resellerIds($user), true) ? Reseller::query()->find($reseller) : null;

        return new ResellerResource($model ?? abort(404));
    }
}
