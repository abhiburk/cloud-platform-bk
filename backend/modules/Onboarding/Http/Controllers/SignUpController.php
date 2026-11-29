<?php

declare(strict_types=1);

namespace Modules\Onboarding\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\PortalSignUp;
use Modules\Onboarding\Application\Journey;
use Modules\Onboarding\Application\OnboardingRules;
use Modules\Onboarding\Domain\Models\TermsAcceptance;
use Modules\Onboarding\Domain\RegistrationClosed;
use Modules\Shared\Domain\Scalar;

/** Self-service sign-up (Phase 14A v2). The tenant comes from the host only. */
final readonly class SignUpController
{
    public function __construct(private OnboardingRules $rules, private PortalSignUp $users) {}

    /**
     * Public: what the sign-up page needs to know (whether sign-up is open, whether a phone number is required, and
     * the terms version to accept).
     */
    public function settings(): JsonResponse
    {
        $rules = $this->rules->current();

        return new JsonResponse(['data' => ['object' => 'signup_settings', 'registration' => $rules['registration'],
            'phone_required' => $rules['phone_required'], 'terms_version' => $rules['terms_version']]]);
    }

    /**
     * Create an account. Always answers the same way, whether or not the address already has an account (then its
     * owner gets a password-reset email instead): check your inbox for the verification link.
     */
    public function register(Request $request): JsonResponse
    {
        $rules = $this->rules->current();
        if ($rules['registration'] !== 'open') {
            throw new RegistrationClosed;
        }
        $request->merge(['phone' => Journey::phone($request->input('phone'))]);
        $data = Scalar::map($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:strict', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'phone' => [$rules['phone_required'] ? 'required' : 'nullable', 'string', Journey::PHONE_RULE],
            'terms' => ['accepted'],
            /** Leave empty. Filled in by bots only; such requests get the usual answer and create nothing. */
            'website' => ['nullable', 'string', 'max:255'],
        ], ['terms.accepted' => 'Please accept the terms to create an account.', 'phone.regex' => Journey::PHONE_MESSAGE]));

        if (! filled($data['website'] ?? null)) {
            DB::transaction(function () use ($data, $rules, $request): void {
                $userId = $this->users->register(['name' => Scalar::string($data['name']), 'email' => Scalar::string($data['email']), 'password' => Scalar::string($data['password']),
                    'phone' => Scalar::nullableString($data['phone'] ?? null)]);
                if ($userId !== null) {
                    TermsAcceptance::query()->create(['portal_user_id' => $userId, 'terms_version' => $rules['terms_version'] ?? 'unversioned',
                        'accepted_at' => Date::now(), 'ip_address' => $request->ip()]);
                }
            });
        }

        return new JsonResponse(['data' => ['object' => 'signup', 'message' => 'Check your inbox: we sent a link to confirm your email address.']], 202);
    }
}
