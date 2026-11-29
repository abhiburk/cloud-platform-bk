<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

interface CustomerRecipients
{
    /**
     * Active members of the customer, optionally only those holding a portal permission there.
     *
     * @return list<Recipient>
     */
    public function recipients(string $customerId, ?string $permission = null): array;
}
