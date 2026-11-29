<?php

declare(strict_types=1);

namespace Modules\Platform\Contracts;

/** What a tenant email shows of the tenant's brand (Phase 17). URLs are absolute. */
final readonly class EmailBrand
{
    /** @param  list<string>  $verifiedHostnames */
    public function __construct(
        public string $name,
        public ?string $logoUrl,
        public ?string $primaryColor,
        public ?string $supportEmail,
        public ?string $legalName,
        public ?string $legalAddress,
        public ?string $poweredBy,
        public string $portalUrl,
        public array $verifiedHostnames,
    ) {}
}
