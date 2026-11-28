<?php

declare(strict_types=1);

namespace Modules\Platform\Contracts;

/** Absolute links into the current tenant's portal (its primary verified domain), e.g. for emails. */
interface PortalUrls
{
    /** @param  array<string, string>  $query */
    public function to(string $path, array $query = []): string;
}
