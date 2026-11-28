<?php

declare(strict_types=1);

namespace Modules\Platform\Infrastructure;

use LogicException;
use Modules\Platform\Contracts\PortalUrls;
use Modules\Platform\Domain\Models\TenantDomain;
use Modules\Shared\Contracts\TenantContext;

final readonly class TenantPortalUrls implements PortalUrls
{
    public function __construct(private TenantContext $tenant) {}

    public function to(string $path, array $query = []): string
    {
        $host = TenantDomain::query()->where('tenant_id', $this->tenant->tenantId())->whereNotNull('verified_at')
            ->orderByDesc('is_primary')->orderBy('created_at')->value('hostname');
        if (! is_string($host)) {
            throw new LogicException('The tenant has no verified domain to link to.');
        }

        $scheme = config()->string('cloud-platform.portal.scheme', 'https');

        return "{$scheme}://{$host}/".ltrim($path, '/').($query === [] ? '' : '?'.http_build_query($query));
    }
}
