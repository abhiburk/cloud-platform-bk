<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Http\Resources\MeResource;

final class MeController
{
    /**
     * Get the signed-in user.
     *
     * The user, the customers they belong to, and their roles and permissions in each.
     */
    public function __invoke(Request $request): MeResource
    {
        $user = $request->user();
        abort_unless($user instanceof PortalUser, 401);

        return new MeResource($user);
    }
}
