<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

final readonly class StaffMember
{
    public function __construct(public string $id, public string $name, public string $email) {}
}
