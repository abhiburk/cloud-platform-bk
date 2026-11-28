<?php

declare(strict_types=1);

namespace Tests\Support;

use Modules\Billing\Contracts\BillingProvider;
use Modules\Billing\Contracts\Data\PreauthorizationRequest;
use Modules\Billing\Contracts\Data\PreauthorizationResult;
use Modules\Billing\Contracts\Data\ResourceRegistration;
use Modules\Billing\Contracts\Exceptions\BillingRefused;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;

/** TEST-ONLY billing engine with scripted answers; records every call. */
final class FakeBillingProvider implements BillingProvider
{
    public static bool $configured = true;

    /** 'approve' | 'refuse' | 'unavailable' */
    public static string $preauthorization = 'approve';

    /** 'ok' | 'refuse' | 'unavailable' */
    public static string $registration = 'ok';

    /** @var list<string> */
    public static array $calls = [];

    public static function install(): void
    {
        self::$configured = true;
        self::$preauthorization = 'approve';
        self::$registration = 'ok';
        self::$calls = [];
        config(['cloud-platform.billing.provider' => self::class]);
    }

    public function isConfigured(): bool
    {
        return self::$configured;
    }

    public function preauthorize(PreauthorizationRequest $request): PreauthorizationResult
    {
        self::$calls[] = "preauthorize:{$request->mode->value}:{$request->orderId}";

        return match (self::$preauthorization) {
            'refuse' => PreauthorizationResult::refused('Credit limit exceeded'),
            'unavailable' => throw new BillingUnavailable('Billing timed out'),
            default => PreauthorizationResult::approved('hold-'.substr($request->orderId, 0, 8)),
        };
    }

    public function releasePreauthorization(string $reference): void
    {
        self::$calls[] = "release:{$reference}";
    }

    public function registerResource(ResourceRegistration $registration): string
    {
        self::$calls[] = "register:{$registration->policy->value}:{$registration->resourceId}";

        return match (self::$registration) {
            'refuse' => throw new BillingRefused('Unknown offering code'),
            'unavailable' => throw new BillingUnavailable('Billing is down'),
            default => 'bill-'.substr($registration->resourceId, 0, 8),
        };
    }
}
