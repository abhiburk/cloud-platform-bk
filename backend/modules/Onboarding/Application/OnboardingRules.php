<?php

declare(strict_types=1);

namespace Modules\Onboarding\Application;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\Onboarding\Domain\Models\OnboardingSettings;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;

/** The provider's onboarding settings: stored values on top of safe defaults (registration closed, prepaid only). */
final readonly class OnboardingRules
{
    public function __construct(private Audit $audit) {}

    /**
     * @return array{registration: string, phone_required: bool, allowed_countries: list<string>, allowed_currencies: list<string>, payment_models: list<string>, tickets_during_onboarding: bool, terms_version: string|null}
     */
    public function current(): array
    {
        $s = OnboardingSettings::query()->first();

        return [
            'registration' => $s->registration ?? 'closed',
            'phone_required' => $s->phone_required ?? false,
            'allowed_countries' => Scalar::strings($s->allowed_countries ?? []),
            'allowed_currencies' => Scalar::strings($s->allowed_currencies ?? []),
            'payment_models' => Scalar::strings($s->payment_models ?? ['prepaid']),
            'tickets_during_onboarding' => $s->tickets_during_onboarding ?? false,
            'terms_version' => $s?->terms_version,
        ];
    }

    /** @param  array<string, mixed>  $values */
    public function save(array $values, ?Authenticatable $actor): void
    {
        $valid = Scalar::map(Validator::make($values, [
            'registration' => ['required', Rule::in(['open', 'invitation', 'closed'])],
            'phone_required' => ['required', 'boolean'],
            'allowed_countries' => ['present', 'array'],
            'allowed_countries.*' => ['string', 'size:2', 'alpha', 'distinct'],
            'allowed_currencies' => ['present', 'array'],
            'allowed_currencies.*' => ['string', 'size:3', 'alpha', 'distinct'],
            'payment_models' => ['required', 'array', 'min:1'],
            'payment_models.*' => [Rule::in(['prepaid', 'postpaid']), 'distinct'],
            'tickets_during_onboarding' => ['required', 'boolean'],
            'terms_version' => ['nullable', 'string', 'max:50'],
        ])->validate());
        foreach (['allowed_countries', 'allowed_currencies'] as $list) {
            $valid[$list] = array_values(array_map(strtoupper(...), Scalar::strings(is_iterable($valid[$list] ?? null) ? $valid[$list] : [])));
        }
        $valid['payment_models'] = array_values(Scalar::strings(is_iterable($valid['payment_models'] ?? null) ? $valid['payment_models'] : []));

        $before = $this->current();
        $settings = OnboardingSettings::query()->first() ?? new OnboardingSettings;
        $settings->fill($valid)->save();
        $this->audit->record('onboarding.settings_saved', $settings, ['from' => $before, 'to' => $this->current()], $actor);
    }
}
