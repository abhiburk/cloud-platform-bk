<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

/** Who an identity provider says signed in. */
final readonly class SsoIdentity
{
    public function __construct(
        public string $subject,
        public ?string $email,
        public bool $emailVerified,
        public ?string $name,
    ) {}
}
