<?php

declare(strict_types=1);

namespace Modules\Platform\Domain\Models;

use Modules\Shared\Domain\TenantModel;

/**
 * A re-encoded branding image on the private disk, served by content hash.
 *
 * @property string $id
 * @property string $kind logo_light|logo_dark|favicon|login_image
 * @property string $path
 * @property string $mime
 * @property int $size
 * @property int $width
 * @property int $height
 * @property string $sha256
 */
final class TenantAsset extends TenantModel
{
    protected $guarded = [];

    public function url(): string
    {
        return "/api/v1/portal/assets/{$this->kind}/{$this->sha256}";
    }
}
