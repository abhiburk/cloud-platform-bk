<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

final readonly class PreauthorizationResult
{
    private function __construct(
        public bool $approved,
        public ?string $reference,
        public ?string $reason,
    ) {}

    public static function approved(?string $reference = null): self
    {
        return new self(true, $reference, null);
    }

    public static function refused(string $reason): self
    {
        return new self(false, null, $reason);
    }
}
