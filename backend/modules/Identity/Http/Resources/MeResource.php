<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Identity\Application\Authorizer;
use Modules\Identity\Domain\Models\Membership;
use Modules\Identity\Domain\Models\PortalUser;

/** @mixin PortalUser */
final class MeResource extends JsonResource
{
    /**
     * @return array{
     *     id: string, object: 'user', name: string, email: string,
     *     memberships: list<array{customer_id: string, roles: list<string>, permissions: list<string>}>
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var PortalUser $user */
        $user = $this->resource;
        $authorizer = app(Authorizer::class);

        return [
            'id' => $user->id,
            'object' => 'user',
            'name' => $user->name,
            'email' => $user->email,
            'memberships' => array_values($user->memberships()->orderBy('created_at')->get()->map(static fn (Membership $m): array => [
                'customer_id' => $m->customer_id,
                'roles' => $authorizer->portalRoles($user, $m->customer_id),
                'permissions' => $authorizer->portalPermissions($user, $m->customer_id),
            ])->all()),
        ];
    }
}
