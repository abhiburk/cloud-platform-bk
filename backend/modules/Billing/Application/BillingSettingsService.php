<?php

declare(strict_types=1);

namespace Modules\Billing\Application;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Modules\Billing\Contracts\BillingPolicy;
use Modules\Billing\Contracts\BillingSettingsStore;
use Modules\Billing\Contracts\PreauthorizationMode;
use Modules\Billing\Domain\Models\BillingSettings;
use Modules\Shared\Infrastructure\Audit\Audit;

final readonly class BillingSettingsService implements BillingSettingsStore
{
    public function __construct(private Audit $audit) {}

    public function current(): array
    {
        $settings = BillingSettings::query()->first();

        return [
            'default_policy' => $settings->default_policy ?? BillingPolicy::None->value,
            'default_preauthorization_mode' => $settings->default_preauthorization_mode ?? PreauthorizationMode::PriceCheck->value,
        ];
    }

    public function save(string $policy, string $mode, ?Authenticatable $actor): void
    {
        if (BillingPolicy::tryFrom($policy) === null) {
            throw ValidationException::withMessages(['default_policy' => 'Unknown billing workflow.']);
        }
        if (PreauthorizationMode::tryFrom($mode)?->enabled() !== true) {
            throw ValidationException::withMessages(['default_preauthorization_mode' => 'Choose price check or credit check.']);
        }

        $before = $this->current();
        $settings = BillingSettings::query()->first() ?? new BillingSettings;
        $settings->fill(['default_policy' => $policy, 'default_preauthorization_mode' => $mode])->save();
        $this->audit->record('billing.settings_changed', null, ['before' => $before, 'after' => $this->current()], $actor);
    }
}
