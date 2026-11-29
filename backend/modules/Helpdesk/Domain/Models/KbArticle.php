<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * @property string $id
 * @property string|null $category_id
 * @property string $title
 * @property string $slug
 * @property string $body sanitised HTML
 * @property string $visibility public|customers
 * @property bool $published
 * @property CarbonImmutable $updated_at
 */
final class KbArticle extends TenantModel
{
    protected $guarded = [];

    protected $hidden = ['search'];

    protected function casts(): array
    {
        return ['published' => 'boolean'];
    }
}
