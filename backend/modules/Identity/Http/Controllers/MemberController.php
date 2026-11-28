<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Customers\Contracts\CustomerRef;
use Modules\Identity\Application\Authorizer;
use Modules\Identity\Domain\Models\Membership;
use Modules\Identity\Domain\Models\PortalUser;

final class MemberController
{
    /**
     * List a customer's users.
     *
     * Direct members of the customer and their roles. Needs members.view in that customer.
     *
     * @response array{data: list<array{id: string, object: 'member', name: string, email: string, roles: list<string>}>}
     */
    public function index(Request $request, string $customer, Authorizer $authorizer): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);
        $ref = new CustomerRef($customer);
        abort_unless($user->can('customer.view', $ref), 404);
        abort_unless($user->can('members.view', $ref), 403);

        $members = PortalUser::query()
            ->whereIn('id', Membership::query()->where('customer_id', $customer)->select('portal_user_id'))
            ->orderBy('name')->get()
            ->map(static fn (PortalUser $member): array => [
                'id' => $member->id,
                'object' => 'member',
                'name' => $member->name,
                'email' => $member->email,
                'roles' => $authorizer->portalRoles($member, $customer),
            ]);

        return new JsonResponse(['data' => array_values($members->all())]);
    }
}
