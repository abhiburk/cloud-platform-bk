<?php

declare(strict_types=1);

namespace Modules\Webhooks\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * @property string $id
 * @property string $customer_id
 * @property string $url
 * @property string|null $description
 * @property list<string> $event_types
 * @property string $secret encrypted
 * @property string $status active|disabled
 * @property int $consecutive_failures
 * @property string|null $disabled_reason
 * @property CarbonImmutable $created_at
 */
final class WebhookEndpoint extends TenantModel
{
    protected $guarded = [];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['event_types' => 'array', 'secret' => 'encrypted', 'consecutive_failures' => 'integer'];
    }

    public function wants(string $type): bool
    {
        foreach ($this->event_types as $pattern) {
            if ($pattern === '*' || $pattern === $type || (str_ends_with($pattern, '.*') && str_starts_with($type, substr($pattern, 0, -1)))) {
                return true;
            }
        }

        return false;
    }
}
