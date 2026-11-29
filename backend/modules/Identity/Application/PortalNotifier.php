<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Modules\Customers\Contracts\CustomerRef;
use Modules\Identity\Domain\Models\Membership;
use Modules\Identity\Domain\Models\PortalNotification;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Shared\Contracts\CustomerNotifier;

final readonly class PortalNotifier implements CustomerNotifier
{
    public function notify(string $customerId, string $kind, string $title, ?string $body = null, ?string $link = null, ?string $permission = null): void
    {
        $ref = new CustomerRef($customerId);
        $members = PortalUser::query()->whereIn('id', Membership::query()->where('customer_id', $customerId)->select('portal_user_id'))
            ->where('status', 'active')->get();
        foreach ($members as $member) {
            if ($permission !== null && ! $member->can($permission, $ref)) {
                continue;
            }
            PortalNotification::query()->create([
                'portal_user_id' => $member->id, 'customer_id' => $customerId, 'kind' => Str::limit($kind, 60, ''),
                'title' => Str::limit($title, 195), 'body' => $body === null ? null : Str::limit($body, 990), 'link' => $link, 'created_at' => Date::now(),
            ]);
        }
    }
}
