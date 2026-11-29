<?php

declare(strict_types=1);

namespace Modules\Notifications\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * A tenant's version of a catalogue template (stored sanitised; absent = built-in default).
 *
 * @property string $id
 * @property string $key
 * @property bool $enabled
 * @property string $subject
 * @property string $html_body
 * @property string|null $sender_name
 * @property string|null $sender_email
 * @property int $version
 * @property CarbonImmutable $updated_at
 */
final class EmailTemplate extends TenantModel
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'version' => 'integer'];
    }
}
