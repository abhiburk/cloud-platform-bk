<?php

declare(strict_types=1);

namespace Modules\Billing\Infrastructure\CloudBill;

use Carbon\CarbonImmutable;
use Modules\Billing\Contracts\BillingDirectory;
use Modules\Billing\Contracts\BillingPolicy;
use Modules\Billing\Contracts\BillingProvider;
use Modules\Billing\Contracts\Data\BillableUsage;
use Modules\Billing\Contracts\Data\BillingAccountSummary;
use Modules\Billing\Contracts\Data\BillingCustomer;
use Modules\Billing\Contracts\Data\BillingHealth;
use Modules\Billing\Contracts\Data\BillingOffering;
use Modules\Billing\Contracts\Data\BillingResourceEvent;
use Modules\Billing\Contracts\Data\CustomerProfile;
use Modules\Billing\Contracts\Data\EnforcementDirective;
use Modules\Billing\Contracts\Data\InventoryEntry;
use Modules\Billing\Contracts\Data\InvoiceSummary;
use Modules\Billing\Contracts\Data\PreauthorizationRequest;
use Modules\Billing\Contracts\Data\PreauthorizationResult;
use Modules\Billing\Contracts\Data\ReconciliationResult;
use Modules\Billing\Contracts\Data\ResourceRegistration;
use Modules\Billing\Contracts\Data\UsageDeliveryResult;
use Modules\Billing\Contracts\Data\WalletSummary;
use Modules\Billing\Contracts\Exceptions\BillingRefused;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;
use Modules\Billing\Contracts\PreauthorizationMode;
use Modules\Billing\Domain\Models\BillingCustomerLink;
use Modules\Billing\Domain\Models\BillingSettings;
use Modules\Shared\Domain\Scalar;

/**
 * CloudBill adapter (Phase 14, ADR-0032) on CloudBill integration contract v1 — remote or bundled CloudBill alike,
 * only the configured URL differs. Mapping:
 *
 *   registerResource     POST /resources            event_id register:<resource uuid>, external id = CMP resource UUID,
 *                                                     customer_reference = CMP customer UUID (Q-16, provisional)
 *   recordResourceEvent  POST /resource-events      suspended | resumed | terminated with the real occurred_at
 *   deliverUsage         POST /usage-batches        ≤ 1,000 events; corrections as signed deltas with correction_of
 *   reconcile            POST /resource-inventory-syncs
 *   preauthorize         price_check: POST /pricing/quotes; credit_check: GET /billing-accounts/{id}/credit
 *   health               GET /me, GET /integrations/{id}/health
 *   enforcement          GET /enforcement-actions[/{id}], POST /enforcement-actions/{id}/acknowledge (Phase 15)
 *
 * Subscriptions are not created: CloudBill binds resources to subscription items in its resource-resolution phase
 * (Q-17); the subscription reference of `existing_subscription` travels as metadata only.
 */
final class CloudBillBillingProvider implements BillingDirectory, BillingProvider
{
    private const TERMINAL_CONFLICTS = ['resource_already_registered', 'resource_event_conflict'];

    public function isConfigured(): bool
    {
        $settings = BillingSettings::query()->first();

        return $settings !== null && filled($settings->cloudbill_url) && filled($settings->cloudbill_api_key);
    }

    public function preauthorize(PreauthorizationRequest $request): PreauthorizationResult
    {
        $link = BillingCustomerLink::query()->where('customer_id', $request->customerId)->first();
        if ($link === null) {
            return PreauthorizationResult::refused('This customer is not linked to billing yet.');
        }

        try {
            if ($request->mode === PreauthorizationMode::CreditCheck) {
                if ($link->billing_account_id === null) {
                    return PreauthorizationResult::refused('Choose the customer\'s billing account before credit checks.');
                }
                $credit = self::data($this->client()->get("billing-accounts/{$link->billing_account_id}/credit"));

                return ($credit['over_limit'] ?? false) === true
                    ? PreauthorizationResult::refused('The billing account is over its credit limit.')
                    : PreauthorizationResult::approved();
            }

            if ($request->offeringCode === null) {
                return PreauthorizationResult::refused('The offering has no billing offering code.');
            }
            // Asks only whether a price exists for this customer; the CMP never looks at the amounts.
            $this->client()->write('POST', 'pricing/quotes', array_filter([
                'customer_id' => $link->cloudbill_customer_id,
                'billing_account_id' => $link->billing_account_id,
                'items' => [['offering' => $request->offeringCode, 'quantity' => '1']],
            ]), "quote:{$request->orderId}");

            return PreauthorizationResult::approved();
        } catch (BillingRefused $refused) {
            return PreauthorizationResult::refused($refused->getMessage());
        }
    }

    public function releasePreauthorization(string $reference): void
    {
        // Price and credit checks reserve nothing; wallet holds stay disabled until Q-10 is answered.
    }

    public function registerResource(ResourceRegistration $registration): string
    {
        if ($registration->offeringCode === null) {
            throw new BillingRefused('The offering has no billing offering code; set it on the technical offering.', 'offering_not_mapped');
        }
        $body = array_filter([
            'event_id' => "register:{$registration->resourceId}",
            'external_resource_type' => $registration->resourceType,
            'external_resource_id' => $registration->resourceId,
            'customer_reference' => $registration->customerId,
            'offering_reference' => $registration->offeringCode,
            'service_reference' => $registration->serviceCode,
            'quantity' => '1',
            'metadata' => array_filter([
                'order_id' => $registration->orderId,
                'subscription_reference' => $registration->policy === BillingPolicy::ExistingSubscription ? $registration->subscriptionReference : null,
            ]) ?: null,
            'started_at' => $registration->startedAt->utc()->toIso8601ZuluString(),
        ], static fn (mixed $v): bool => $v !== null);

        try {
            $resource = self::data($this->client()->write('POST', 'resources', $body, "register:{$registration->resourceId}"));
        } catch (BillingRefused $refused) {
            // Already registered (an earlier attempt with other details, or by someone else): adopt it, never duplicate.
            $existing = in_array($refused->reason, self::TERMINAL_CONFLICTS, true) ? $this->findResource($registration->resourceType, $registration->resourceId) : null;
            if ($existing === null) {
                throw $refused;
            }
            $resource = $existing;
        }

        return Scalar::string($resource['id'] ?? null);
    }

    public function recordResourceEvent(BillingResourceEvent $event): void
    {
        $this->client()->write('POST', 'resource-events', [
            'event_id' => $event->eventId,
            'type' => $event->type,
            'external_resource_type' => $event->resourceType,
            'external_resource_id' => $event->resourceId,
            'occurred_at' => $event->occurredAt->utc()->toIso8601ZuluString(),
        ], $event->eventId);
    }

    public function deliverUsage(string $batchKey, array $usage): UsageDeliveryResult
    {
        $events = array_map(static fn (BillableUsage $u): array => array_filter([
            'event_id' => $u->eventId,
            'meter' => $u->meter,
            'quantity' => $u->quantity,
            'occurred_at' => $u->occurredAt->utc()->toIso8601ZuluString(),
            'resource' => ['type' => $u->resourceType, 'external_id' => $u->resourceId],
            'correction_of' => $u->correctionOf,
            'properties' => $u->properties === [] ? null : $u->properties,
        ], static fn (mixed $v): bool => $v !== null), $usage);

        $batch = self::data($this->client()->write('POST', 'usage-batches', ['batch_key' => $batchKey, 'events' => $events], $batchKey));
        $rejected = [];
        foreach (is_array($batch['errors'] ?? null) ? $batch['errors'] : [] as $error) {
            if (is_array($error)) {
                $eventId = is_string($error['event_id'] ?? null) ? $error['event_id'] : ($usage[Scalar::int($error['index'] ?? -1)]->eventId ?? null);
                if ($eventId !== null) {
                    $rejected[$eventId] = trim(Scalar::string($error['code'] ?? '').': '.Scalar::string($error['message'] ?? ''), ': ');
                }
            }
        }

        return new UsageDeliveryResult(is_string($batch['id'] ?? null) ? $batch['id'] : null,
            Scalar::int($batch['events_accepted'] ?? 0), Scalar::int($batch['events_duplicate'] ?? 0), $rejected);
    }

    public function reconcile(string $syncKey, CarbonImmutable $asOf, array $resources): ReconciliationResult
    {
        $sync = self::data($this->client()->write('POST', 'resource-inventory-syncs', [
            'sync_key' => $syncKey,
            'as_of' => $asOf->utc()->toIso8601ZuluString(),
            'resources' => array_map(static fn (InventoryEntry $r): array => [
                'external_resource_type' => $r->resourceType, 'external_resource_id' => $r->resourceId, 'status' => $r->status,
            ], $resources),
        ], $syncKey));

        $summary = [];
        foreach (Scalar::map($sync['summary'] ?? null) as $key => $value) {
            $summary[(string) $key] = Scalar::int($value);
        }
        /** @var list<array<string, mixed>> $discrepancies */
        $discrepancies = array_values(array_filter(is_array($sync['discrepancies'] ?? null) ? $sync['discrepancies'] : [], 'is_array'));

        return new ReconciliationResult($summary, $discrepancies);
    }

    public function declareResourceTypes(array $types): void
    {
        foreach ($types as $code => $name) {
            $this->client()->write('PUT', 'resource-types/'.rawurlencode($code), ['name' => $name], "resource-type:{$code}");
        }
    }

    public function health(): BillingHealth
    {
        if (! $this->isConfigured()) {
            return new BillingHealth('not_configured', 'No CloudBill connection is configured.');
        }
        try {
            $me = self::data($this->client()->get('me'));
            $integration = is_array($me['integration'] ?? null) ? $me['integration'] : [];
            $id = is_string($integration['id'] ?? null) ? $integration['id'] : null;
            $name = Scalar::string($integration['name'] ?? null);
        } catch (BillingUnavailable|BillingRefused $exception) {
            return new BillingHealth('unreachable', $exception->getMessage());
        }
        if ($id === null) {
            return new BillingHealth('unhealthy', 'CloudBill did not identify the integration.');
        }

        try {
            $health = self::data($this->client()->get("integrations/{$id}/health"));
        } catch (BillingUnavailable|BillingRefused $exception) {
            return new BillingHealth('ok', "Connected as {$name}. Integration health is not readable with this key ({$exception->getMessage()}).", $id);
        }
        $status = Scalar::string($health['status'] ?? 'unknown');
        $signals = array_filter(array_map(static fn (mixed $s): string => is_array($s) ? trim(Scalar::string($s['area'] ?? '').': '.Scalar::string($s['message'] ?? $s['status'] ?? ''), ': ') : '',
            is_array($health['signals'] ?? null) ? $health['signals'] : []));

        return new BillingHealth(in_array($status, ['ok', 'degraded', 'unhealthy', 'unknown'], true) ? $status : 'unknown',
            "Connected as {$name}.".($signals === [] ? '' : ' '.implode(' ', array_map(static fn (string $m): string => rtrim($m, '.').'.', $signals))), $id);
    }

    public function subscribeWebhooks(string $url, array $eventTypes): array
    {
        $endpoint = self::data($this->client()->write('POST', 'webhook-endpoints', ['url' => $url, 'event_types' => $eventTypes], 'webhook-endpoint:'.hash('sha256', $url)));

        return ['id' => Scalar::string($endpoint['id'] ?? null), 'secret' => Scalar::nullableString($endpoint['secret'] ?? null)];
    }

    public function enforcementDirectives(): array
    {
        // Default filter is status=open, oldest first (contract §6.2). shortcut: first page (100); the next run takes the rest.
        $rows = $this->client()->get('enforcement-actions', ['limit' => 100])['data'] ?? [];

        return array_values(array_map(self::directiveFrom(...), array_filter(is_array($rows) ? $rows : [], 'is_array')));
    }

    public function enforcementDirective(string $id): ?EnforcementDirective
    {
        try {
            return self::directiveFrom(self::data($this->client()->get('enforcement-actions/'.rawurlencode($id))));
        } catch (BillingRefused) {
            return null; // not ours (directives are visible only to the owning integration) or unknown
        }
    }

    public function acknowledgeEnforcement(EnforcementDirective $directive, string $result, string $message, \DateTimeInterface $occurredAt): void
    {
        $this->client()->write('POST', 'enforcement-actions/'.rawurlencode($directive->id).'/acknowledge', [
            'result' => $result,
            'message' => mb_substr($message, 0, 1000),
            'occurred_at' => CarbonImmutable::instance($occurredAt)->utc()->toIso8601ZuluString(),
        ], "enforcement-ack:{$directive->id}:{$directive->retryCount}:{$result}");
    }

    /** @param  array<mixed>  $d */
    private static function directiveFrom(array $d): EnforcementDirective
    {
        $resource = Scalar::map($d['resource'] ?? null);
        $account = Scalar::map($d['billing_account'] ?? null);

        return new EnforcementDirective(
            Scalar::string($d['id'] ?? null), Scalar::string($d['action'] ?? null), Scalar::string($d['scope'] ?? null), Scalar::string($d['status'] ?? null),
            Scalar::int($d['retry_count'] ?? 0), Scalar::int($d['version'] ?? 0), Scalar::string($d['reason_code'] ?? null), Scalar::nullableString($d['reason_note'] ?? null),
            Scalar::nullableString($resource['id'] ?? null), Scalar::nullableString($resource['external_resource_type'] ?? null), Scalar::nullableString($resource['external_resource_id'] ?? null),
            Scalar::nullableString($account['id'] ?? null), Scalar::nullableString($account['customer_external_id'] ?? null),
            Scalar::nullableString($d['approved_at'] ?? null), Scalar::nullableString($d['issued_at'] ?? null),
        );
    }

    public function customer(string $billingCustomerId): ?BillingCustomer
    {
        try {
            return self::customerFrom(self::data($this->client()->get('customers/'.rawurlencode($billingCustomerId))));
        } catch (BillingRefused) {
            return null;
        }
    }

    public function createCustomer(CustomerProfile $profile): BillingCustomer
    {
        return self::customerFrom(self::data($this->client()->write('POST', 'customers', array_filter([
            'type' => $profile->type === 'individual' ? 'individual' : 'business',
            'legal_name' => $profile->legalName,
            'display_name' => $profile->displayName,
            'email' => $profile->email,
            'phone' => $profile->phone,
            'country_code' => $profile->countryCode,
            'external_id' => $profile->customerId,
        ], static fn (mixed $v): bool => $v !== null), "customer:{$profile->customerId}")));
    }

    public function billingAccounts(string $billingCustomerId): array
    {
        $accounts = $this->client()->get('customers/'.rawurlencode($billingCustomerId).'/billing-accounts')['data'] ?? [];

        return array_values(array_map(static fn (array $a): BillingAccountSummary => new BillingAccountSummary(
            Scalar::string($a['id'] ?? null), Scalar::string($a['name'] ?? null), Scalar::string($a['currency'] ?? null), Scalar::string($a['status'] ?? null),
        ), array_filter(is_array($accounts) ? $accounts : [], 'is_array')));
    }

    public function offering(string $code): ?BillingOffering
    {
        try {
            $offering = self::data($this->client()->get('catalog/offerings/'.rawurlencode($code)));
        } catch (BillingRefused) {
            return null;
        }

        return new BillingOffering(Scalar::string($offering['code'] ?? $code), Scalar::string($offering['status'] ?? null), ($offering['available'] ?? false) === true);
    }

    public function invoices(string $billingAccountId, int $limit = 25): array
    {
        $rows = $this->client()->get('invoices', ['billing_account_id' => $billingAccountId, 'limit' => $limit])['data'] ?? [];
        $invoices = array_map(self::invoiceFrom(...), array_filter(is_array($rows) ? $rows : [], 'is_array'));

        return array_values(array_filter($invoices, static fn (InvoiceSummary $i): bool => $i->billingAccountId === $billingAccountId && $i->status !== 'draft'));
    }

    public function invoice(string $invoiceId): ?InvoiceSummary
    {
        try {
            return self::invoiceFrom(self::data($this->client()->get('invoices/'.rawurlencode($invoiceId))));
        } catch (BillingRefused) {
            return null;
        }
    }

    public function invoicePdf(string $invoiceId): string
    {
        return $this->client()->download('invoices/'.rawurlencode($invoiceId).'/pdf');
    }

    public function wallet(string $billingAccountId): ?WalletSummary
    {
        try {
            $w = self::data($this->client()->get('billing-accounts/'.rawurlencode($billingAccountId).'/wallet'));
        } catch (BillingRefused) {
            return null; // no wallet (postpaid account)
        }
        $amount = static fn (mixed $v): ?string => is_array($v) ? Scalar::nullableString($v['amount'] ?? null) : Scalar::nullableString($v);

        return new WalletSummary(Scalar::string($w['currency'] ?? null), Scalar::string($w['status'] ?? null), (string) $amount($w['cash_balance'] ?? null),
            $amount($w['available'] ?? null), $amount($w['low_balance_threshold'] ?? null));
    }

    /** @param  array<mixed>  $i */
    private static function invoiceFrom(array $i): InvoiceSummary
    {
        $money = static fn (mixed $v): string => is_array($v) ? Scalar::string($v['amount'] ?? null) : Scalar::string($v);

        return new InvoiceSummary(Scalar::string($i['id'] ?? null), Scalar::nullableString($i['number'] ?? null), Scalar::string($i['status'] ?? null),
            Scalar::nullableString($i['billing_account_id'] ?? null), Scalar::string($i['currency'] ?? null), Scalar::nullableString($i['issue_date'] ?? null),
            Scalar::nullableString($i['due_date'] ?? null), $money($i['total'] ?? null), $money($i['amount_due'] ?? null));
    }

    /** @return array<string, mixed>|null */
    private function findResource(string $type, string $id): ?array
    {
        $found = $this->client()->get('resources', ['filter' => ['external_resource_type' => $type, 'external_resource_id' => $id, 'status' => 'active']])['data'] ?? [];
        $first = is_array($found) ? ($found[0] ?? null) : null;

        /** @var array<string, mixed>|null $first */
        return is_array($first) ? $first : null;
    }

    private function client(): CloudBillClient
    {
        $settings = BillingSettings::query()->first();
        if ($settings === null || blank($settings->cloudbill_url) || blank($settings->cloudbill_api_key)) {
            throw new BillingUnavailable('No CloudBill connection is configured.');
        }

        return new CloudBillClient((string) $settings->cloudbill_url, (string) $settings->cloudbill_api_key, config()->integer('cloud-platform.billing.timeout_seconds', 15));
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

    /** @param  array<string, mixed>  $c */
    private static function customerFrom(array $c): BillingCustomer
    {
        $references = [];
        foreach (is_array($c['external_references'] ?? null) ? $c['external_references'] : [] as $reference) {
            $value = is_array($reference) ? ($reference['external_id'] ?? $reference['value'] ?? null) : $reference;
            if (is_scalar($value)) {
                $references[] = (string) $value;
            }
        }

        return new BillingCustomer(Scalar::string($c['id'] ?? null), Scalar::string($c['display_name'] ?? $c['legal_name'] ?? null), Scalar::string($c['status'] ?? null), $references);
    }
}
