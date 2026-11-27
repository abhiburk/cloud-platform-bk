<?php

declare(strict_types=1);

namespace Modules\Customers\Contracts;

/**
 * Something that belongs to one customer. Passed to permission checks so a portal user's role in *that* customer
 * decides (`$user->can('customer.view', $thing)`), never a role in another customer.
 */
interface CustomerScoped
{
    public function customerId(): string;
}
