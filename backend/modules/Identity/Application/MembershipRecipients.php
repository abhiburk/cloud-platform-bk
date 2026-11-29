<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Modules\Customers\Contracts\CustomerRef;
use Modules\Identity\Contracts\CustomerRecipients;
use Modules\Identity\Contracts\Recipient;
use Modules\Identity\Domain\Models\Membership;
use Modules\Identity\Domain\Models\PortalUser;

final readonly class MembershipRecipients implements CustomerRecipients
{
    public function recipients(string $customerId, ?string $permission = null): array
    {
        $ref = new CustomerRef($customerId);
        $users = PortalUser::query()->whereIn('id', Membership::query()->where('customer_id', $customerId)->select('portal_user_id'))
            ->where('status', PortalUser::STATUS_ACTIVE)->orderBy('id')->get();

        return array_values($users->filter(static fn (PortalUser $u): bool => $permission === null || $u->can($permission, $ref))
            ->map(static fn (PortalUser $u): Recipient => new Recipient($u->id, $u->name, $u->email, $u->locale))->all());
    }
}
