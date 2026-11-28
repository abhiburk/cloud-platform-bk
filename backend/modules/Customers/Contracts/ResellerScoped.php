<?php

declare(strict_types=1);

namespace Modules\Customers\Contracts;

/** Something that belongs to one reseller; passed to reseller permission checks (`$user->can('reseller.view', $r)`). */
interface ResellerScoped
{
    public function resellerId(): string;
}
