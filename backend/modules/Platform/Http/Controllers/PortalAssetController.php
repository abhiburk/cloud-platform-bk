<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Modules\Platform\Domain\Models\TenantAsset;
use Symfony\Component\HttpFoundation\Response;

final class PortalAssetController
{
    /**
     * Branding image.
     *
     * A tenant's re-encoded logo, favicon or login image, addressed by content hash (immutable). Only the tenant of
     * this hostname's own images are served.
     *
     * @unauthenticated
     */
    public function __invoke(string $kind, string $sha): Response
    {
        $asset = TenantAsset::query()->where('kind', $kind)->where('sha256', $sha)->first();
        abort_if($asset === null || ! Storage::disk('local')->exists($asset->path), 404);

        return Storage::disk('local')->response($asset->path, null, [
            'Content-Type' => $asset->mime, 'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}
