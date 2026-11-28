<?php

declare(strict_types=1);

namespace Modules\Customers\Contracts;

/** A reseller known only by id, for permission checks in other modules. */
final readonly class ResellerRef implements ResellerScoped
{
    public function __construct(public string $id) {}

    public function resellerId(): string
    {
        return $this->id;
    }
}
