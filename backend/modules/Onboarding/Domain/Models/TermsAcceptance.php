<?php

declare(strict_types=1);

namespace Modules\Onboarding\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * @property string $id
 * @property string $portal_user_id
 * @property string $terms_version
 * @property CarbonImmutable $accepted_at
 * @property string|null $ip_address
 */
final class TermsAcceptance extends TenantModel
{
    public $timestamps = false;

    protected $table = 'terms_acceptances';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['accepted_at' => 'immutable_datetime'];
    }
}
