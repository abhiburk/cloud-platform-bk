<?php

declare(strict_types=1);

namespace Modules\Onboarding\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Onboarding\Application\Journey;
use Modules\Shared\Domain\Scalar;

/**
 * The signed-in user's onboarding (Phase 14A v2, ADR-0039). Every step answers with the full progress document, so
 * the portal always shows what the server decided.
 */
final readonly class OnboardingController
{
    public function __construct(private Journey $journey) {}

    /**
     * Progress: the applicable steps with their status (`complete`, `current`, `waiting`, `action_required`,
     * `rejected`, `upcoming`) and reason, the next step, and billing's latest answer. Polling it also refreshes
     * billing's answer (fallback for webhooks).
     */
    public function show(Request $request): JsonResponse
    {
        return $this->respond($request);
    }

    /** Step: Individual (`individual`) or Business (`company`). */
    public function accountType(Request $request): JsonResponse
    {
        $this->journey->chooseAccountType(self::user($request), $request->string('type')->toString());

        return $this->respond($request);
    }

    /** Step: profile (display name, legal name for businesses, country, phone, time zone, language). */
    public function profile(Request $request): JsonResponse
    {
        $this->journey->saveProfile(self::user($request), Scalar::map($request->only(['name', 'legal_name', 'country_code', 'phone', 'timezone', 'locale'])));

        return $this->respond($request);
    }

    /** What the billing step may offer: countries with states and tax ID types, currencies, payment options. */
    public function billingOptions(): JsonResponse
    {
        return new JsonResponse(['data' => ['object' => 'onboarding_billing_options', ...$this->journey->billingOptions()]]);
    }

    /** Step: billing address, optional tax ID, currency, payment option, billing email. */
    public function billing(Request $request): JsonResponse
    {
        $this->journey->setUpBilling(self::user($request), Scalar::map($request->only(['address', 'tax_id', 'currency', 'payment_model', 'billing_email'])));

        return $this->respond($request);
    }

    /** Switch the payment option (e.g. to prepaid after monthly billing was not approved). */
    public function paymentModel(Request $request): JsonResponse
    {
        $this->journey->changePaymentModel(self::user($request), $request->string('payment_model')->toString());

        return $this->respond($request);
    }

    /** Prepaid: get a billing-hosted page to add funds. The wallet counts only once billing confirms the payment. */
    public function topUp(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => ['object' => 'top_up_link', ...$this->journey->topUp(self::user($request), $request->string('amount')->toString())]], 201);
    }

    private function respond(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->journey->progress(self::user($request))]);
    }

    private static function user(Request $request): string
    {
        return Scalar::string($request->user()?->getAuthIdentifier());
    }
}
