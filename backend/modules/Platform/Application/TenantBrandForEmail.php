<?php

declare(strict_types=1);

namespace Modules\Platform\Application;

use Illuminate\Support\Facades\DB;
use Modules\Platform\Contracts\EmailBrand;
use Modules\Platform\Contracts\PortalUrls;
use Modules\Platform\Contracts\TenantBrand;
use Modules\Platform\Domain\Models\TenantAsset;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;

final readonly class TenantBrandForEmail implements TenantBrand
{
    public function __construct(private BrandingService $branding, private PortalUrls $urls, private TenantContext $tenant) {}

    public function forEmail(): EmailBrand
    {
        $config = $this->branding->portalConfig();
        $b = $this->branding->current();
        $logo = TenantAsset::query()->where('kind', 'logo_light')->first();
        $logoUrl = $logo !== null ? $this->urls->to($logo->url()) : Scalar::nullableString(Scalar::map($config['logo'] ?? null)['light'] ?? null);

        return new EmailBrand(
            Scalar::string($config['name']), $logoUrl, $b->primary_color, $b->support_email, $b->legal_name, $b->legal_address,
            Scalar::nullableString($config['powered_by'] ?? null), $this->urls->to('/'),
            Scalar::strings(DB::table('tenant_domains')->where('tenant_id', $this->tenant->tenantId())->whereNotNull('verified_at')->pluck('hostname')),
        );
    }
}
