<?php

declare(strict_types=1);

namespace Modules\Customers\Contracts;

/** A customer known only by id, for permission checks in other modules (`$user->can('members.view', new CustomerRef($id))`). */
final readonly class CustomerRef implements CustomerScoped
{
    public function __construct(public string $id) {}

    public function customerId(): string
    {
        return $this->id;
    }
}
