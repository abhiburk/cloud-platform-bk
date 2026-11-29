<?php

declare(strict_types=1);

namespace Modules\Onboarding\Domain\Models;

use Modules\Shared\Domain\TenantModel;

/**
 * The provider's onboarding rules (one row per tenant; defaults apply until saved).
 *
 * @property string $id
 * @property string $registration open|invitation|closed
 * @property bool $phone_required
 * @property list<string> $allowed_countries ISO codes; empty = every country billing supports
 * @property list<string> $allowed_currencies ISO codes; empty = every currency billing sells in
 * @property list<string> $payment_models prepaid|postpaid
 * @property bool $tickets_during_onboarding
 * @property string|null $terms_version
 */
final class OnboardingSettings extends TenantModel
{
    protected $table = 'onboarding_settings';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['phone_required' => 'boolean', 'allowed_countries' => 'array', 'allowed_currencies' => 'array', 'payment_models' => 'array', 'tickets_during_onboarding' => 'boolean'];
    }
}
