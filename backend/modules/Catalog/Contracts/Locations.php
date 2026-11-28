<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

interface Locations
{
    public function find(string $locationId): ?LocationRef;
}
