<?php

declare(strict_types=1);

namespace Modules\Billing\Application;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Billing\Contracts\BillingOnboarding;
use Modules\Billing\Contracts\Data\BillingReadiness;
use Modules\Billing\Contracts\Exceptions\BillingRefused;
use Modules\Billing\Domain\Events\BillingReadinessChanged;
use Modules\Billing\Domain\Models\BillingCustomerLink;
use Modules\Billing\Infrastructure\CloudBill\CloudBillBillingProvider;
use Modules\Billing\Infrastructure\CloudBill\CloudBillClient;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;

/**
 * Onboarding on CloudBill's contract v1.1 §12 (ADR-0039): `GET /billing-setup/options`, `GET /pricing/currencies`,
 * `POST /billing-setups`, `GET /billing-accounts/{id}` + `/readiness`, `PATCH /billing-accounts/{id}`,
 * `POST /billing-accounts/{id}/wallet/top-up-links`; webhooks `billing_account.readiness_changed|postpaid_*`.
 */
final readonly class OnboardingBilling implements BillingOnboarding
{
    /** Seconds a cached answer is trusted before polling asks billing again. */
    private const FRESH_SECONDS = 5;

    public function __construct(private BillingIntegration $integration, private TenantContext $tenant) {}

    public function available(): bool
    {
        return (new CloudBillBillingProvider)->isConfigured();
    }

    public function options(): array
    {
        return Cache::remember("billing-setup-options:{$this->tenant->tenantId()}", 600, static function (): array {
            $client = CloudBillClient::forTenant();
            $options = self::data($client->get('billing-setup/options'));
            $currencies = [];
            $rows = $client->get('pricing/currencies')['data'] ?? null;
            foreach (is_array($rows) ? $rows : [] as $row) {
                if (is_array($row) && ($row['status'] ?? null) === 'active' && is_string($row['currency'] ?? null)) {
                    $currencies[] = $row['currency'];
                }
            }

            return [
                'countries' => array_values(array_map(Scalar::map(...), array_filter(is_array($options['countries'] ?? null) ? $options['countries'] : [], is_array(...)))),
                'currencies' => $currencies,
                'payment_models' => Scalar::strings(is_iterable($options['payment_models'] ?? null) ? $options['payment_models'] : []),
            ];
        });
    }

    public function setUp(string $customerId, array $setup, ?Authenticatable $actor): BillingReadiness
    {
        $existing = BillingCustomerLink::query()->where('customer_id', $customerId)->whereNotNull('billing_account_id')->first();
        if ($existing !== null) {
            return $this->readiness($customerId, true) ?? self::state($existing);
        }

        // The key follows the content: a corrected retry after a refusal is a new request, a double click is a replay.
        $key = "onboarding-setup:{$customerId}:".hash('sha256', (string) json_encode($setup));
        $result = self::data(CloudBillClient::forTenant()->write('POST', 'billing-setups', [
            ...$setup, 'customer' => [...$setup['customer'], 'external_id' => $customerId],
        ], $key));
        $customer = Scalar::map($result['customer'] ?? null);
        $account = Scalar::map($result['billing_account'] ?? null);
        $accountId = Scalar::string($account['id'] ?? null);
        if ($accountId === '') {
            throw new BillingRefused('Billing did not return a billing account.');
        }

        $link = $this->integration->linkFromOnboarding($customerId, Scalar::string($customer['id'] ?? null), $customerId, $accountId, $actor);
        $this->store($link, $account, null);

        return $this->readiness($customerId, true) ?? self::state($link->refresh());
    }

    public function readiness(string $customerId, bool $refresh = false): ?BillingReadiness
    {
        $link = BillingCustomerLink::query()->where('customer_id', $customerId)->whereNotNull('billing_account_id')->first();
        if ($link === null) {
            return null;
        }
        if ($refresh && ($link->readiness_checked_at === null || $link->readiness_checked_at->lt(Date::now()->subSeconds(self::FRESH_SECONDS)))) {
            try {
                $client = CloudBillClient::forTenant();
                $this->store($link, self::data($client->get("billing-accounts/{$link->billing_account_id}")), self::data($client->get("billing-accounts/{$link->billing_account_id}/readiness")));
            } catch (\RuntimeException) {
                // Billing unreachable: keep the last answer; the next poll or webhook catches up.
            }
        }

        return self::state($link->refresh());
    }

    public function changePaymentModel(string $customerId, string $paymentModel): BillingReadiness
    {
        $link = BillingCustomerLink::query()->where('customer_id', $customerId)->whereNotNull('billing_account_id')->firstOrFail();
        $account = self::data(CloudBillClient::forTenant()->write('PATCH', "billing-accounts/{$link->billing_account_id}", ['payment_model' => $paymentModel], (string) Str::uuid7()));
        $this->store($link, $account, null);
        $link->forceFill(['readiness_checked_at' => null])->save();

        return $this->readiness($customerId, true) ?? self::state($link);
    }

    public function topUpLink(string $customerId, string $amount, string $returnUrl): array
    {
        $link = BillingCustomerLink::query()->where('customer_id', $customerId)->whereNotNull('billing_account_id')->firstOrFail();
        $data = self::data(CloudBillClient::forTenant()->write('POST', "billing-accounts/{$link->billing_account_id}/wallet/top-up-links",
            ['amount' => $amount, 'return_url' => $returnUrl], (string) Str::uuid7()));

        return ['url' => Scalar::string($data['url'] ?? null), 'expires_at' => Scalar::string($data['expires_at'] ?? null)];
    }

    /**
     * Webhook from billing (already verified and recorded in the inbox): readiness or a credit decision changed.
     *
     * @param  array<string, mixed>  $object  the event's data object
     */
    public function received(string $eventType, array $object): void
    {
        $accountId = Scalar::string($eventType === 'billing_account.readiness_changed' ? ($object['billing_account_id'] ?? null) : ($object['id'] ?? null));
        $link = $accountId === '' ? null : BillingCustomerLink::query()->where('billing_account_id', $accountId)->first();
        if ($link === null) {
            return;
        }
        $eventType === 'billing_account.readiness_changed' ? $this->store($link, [], $object) : $this->store($link, $object, null);
    }

    /**
     * Keeps billing's latest answer: account (payment model, credit decision) and/or readiness. Readiness only moves
     * forward by version, so late or repeated webhooks change nothing.
     *
     * @param  array<string, mixed>  $account
     * @param  array<string, mixed>|null  $readiness
     */
    private function store(BillingCustomerLink $link, array $account, ?array $readiness): void
    {
        $changed = DB::transaction(function () use ($link, $account, $readiness): bool {
            $locked = BillingCustomerLink::query()->whereKey($link->id)->lockForUpdate()->firstOrFail();
            $before = [$locked->payment_model, $locked->postpaid_status, $locked->ready_for_service, $locked->readiness_reason];
            if ($account !== []) {
                $postpaid = Scalar::map($account['postpaid'] ?? null);
                $locked->forceFill(['payment_model' => Scalar::nullableString($account['payment_model'] ?? null),
                    'postpaid_status' => Scalar::nullableString($postpaid['status'] ?? null), 'postpaid_reason' => Scalar::nullableString($postpaid['reason'] ?? null)]);
            }
            $version = is_int($readiness['version'] ?? null) ? $readiness['version'] : null;
            if ($readiness !== null && ($version === null || $locked->readiness_version === null || $version >= $locked->readiness_version)) {
                $locked->forceFill(['ready_for_service' => ($readiness['ready_for_service'] ?? false) === true, 'readiness_reason' => Scalar::nullableString($readiness['reason'] ?? null),
                    'readiness_version' => $version ?? $locked->readiness_version, 'readiness_checked_at' => Date::now()]);
            }
            $locked->save();

            return $before !== [$locked->payment_model, $locked->postpaid_status, $locked->ready_for_service, $locked->readiness_reason];
        });
        if ($changed) {
            BillingReadinessChanged::dispatch($link->customer_id);
        }
    }

    private static function state(BillingCustomerLink $link): BillingReadiness
    {
        return new BillingReadiness((string) $link->billing_account_id, $link->payment_model, $link->postpaid_status, $link->postpaid_reason,
            $link->ready_for_service === true, $link->ready_for_service === true ? null : ($link->readiness_reason ?? 'unknown'));
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    private static function data(array $response): array
    {
        /** @var array<string, mixed> */
        return is_array($response['data'] ?? null) ? $response['data'] : $response;
    }
}
