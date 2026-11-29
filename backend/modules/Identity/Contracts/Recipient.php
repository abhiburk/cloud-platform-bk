<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

final readonly class Recipient
{
    public function __construct(
        public string $portalUserId,
        public string $name,
        public string $email,
        public ?string $locale,
    ) {}
}
