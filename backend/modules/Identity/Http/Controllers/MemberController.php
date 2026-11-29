<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Customers\Contracts\CustomerRef;
use Modules\Identity\Application\Authorizer;
use Modules\Identity\Application\CustomerMembers;
use Modules\Identity\Domain\Models\Membership;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\PermissionCatalog;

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

    /**
     * Add a member.
     *
     * Invites a new person by email (they set their own password) or adds an existing portal user, with one of the
     * portal roles. Only owners can give the owner role. Needs `members.manage`.
     */
    public function store(Request $request, string $customer, CustomerMembers $members): JsonResponse
    {
        $actor = $this->manager($request, $customer);
        $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'name' => ['required', 'string', 'max:120'],
            'role' => ['required', Rule::in(array_keys(PermissionCatalog::PORTAL_ROLES))],
        ]);
        $user = $members->add($customer, $request->string('email')->toString(), $request->string('name')->toString(), $request->string('role')->toString(), $actor);

        return new JsonResponse(['data' => ['id' => $user->id, 'object' => 'member', 'email' => $user->email]], 201);
    }

    /** Change a member's role. Needs `members.manage`; owner changes need an owner; one owner always remains. */
    public function update(Request $request, string $customer, string $member, CustomerMembers $members): JsonResponse
    {
        $actor = $this->manager($request, $customer);
        $request->validate(['role' => ['required', Rule::in(array_keys(PermissionCatalog::PORTAL_ROLES))]]);
        $role = $request->string('role')->toString();
        $members->changeRole($customer, PortalUser::query()->findOrFail($member), $role, $actor);

        return new JsonResponse(['data' => ['id' => $member, 'role' => $role]]);
    }

    /** Remove a member from the customer. Needs `members.manage`; one owner always remains. */
    public function destroy(Request $request, string $customer, string $member, CustomerMembers $members): JsonResponse
    {
        $members->remove($customer, PortalUser::query()->findOrFail($member), $this->manager($request, $customer));

        return new JsonResponse(null, 204);
    }

    private function manager(Request $request, string $customer): PortalUser
    {
        $user = $request->user();
        abort_unless($user instanceof PortalUser, 403);
        $ref = new CustomerRef($customer);
        abort_unless($user->can('customer.view', $ref), 404);
        abort_unless($user->can('members.manage', $ref), 403);

        return $user;
    }
}
