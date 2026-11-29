<?php

declare(strict_types=1);

namespace Modules\Notifications\Domain\Models;

use Modules\Shared\Domain\TenantModel;

/**
 * @property string $id
 * @property string $portal_user_id
 * @property string $category
 * @property bool $portal
 * @property bool $email
 */
final class NotificationPreference extends TenantModel
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['portal' => 'boolean', 'email' => 'boolean'];
    }
}
