<?php

declare(strict_types=1);

namespace Tests\Support;

use Carbon\CarbonImmutable;
use Modules\Billing\Contracts\BillingDirectory;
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

/** TEST-ONLY billing engine with scripted answers; records every call. */
final class FakeBillingProvider implements BillingDirectory, BillingProvider
{
    public static bool $configured = true;

    /** 'approve' | 'refuse' | 'unavailable' */
    public static string $preauthorization = 'approve';

    /** 'ok' | 'refuse' | 'unavailable' */
    public static string $registration = 'ok';

    /** @var list<string> */
    public static array $calls = [];

    /** 'ok' | 'refuse' | 'unavailable' for resource events and usage */
    public static string $events = 'ok';

    /** @var list<BillingResourceEvent> */
    public static array $resourceEvents = [];

    /** @var list<list<BillableUsage>> */
    public static array $usageBatches = [];

    /** @var array<string, string> event id => reason, rejected per event */
    public static array $rejectUsage = [];

    /** @var list<list<InventoryEntry>> */
    public static array $inventories = [];

    /** @var array<string, BillingCustomer> */
    public static array $customers = [];

    /** @var array<string, EnforcementDirective> billing's current view of each directive */
    public static array $directives = [];

    /** @var list<array{id: string, result: string, message: string}> */
    public static array $acks = [];

    public static bool $ackUnavailable = false;

    /** @var list<InvoiceSummary> */
    public static array $invoices = [];

    public static ?WalletSummary $wallet = null;

    public static function install(): void
    {
        self::$configured = true;
        self::$preauthorization = 'approve';
        self::$registration = 'ok';
        self::$calls = [];
        self::$events = 'ok';
        self::$resourceEvents = [];
        self::$usageBatches = [];
        self::$rejectUsage = [];
        self::$inventories = [];
        self::$customers = [];
        self::$directives = [];
        self::$acks = [];
        self::$ackUnavailable = false;
        self::$invoices = [];
        self::$wallet = null;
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

    public function recordResourceEvent(BillingResourceEvent $event): void
    {
        self::$calls[] = "event:{$event->type}:{$event->resourceId}";
        match (self::$events) {
            'refuse' => throw new BillingRefused('CloudBill 409 invalid_resource_event: does not fit', 'invalid_resource_event'),
            'unavailable' => throw new BillingUnavailable('Billing is down'),
            default => self::$resourceEvents[] = $event,
        };
    }

    public function deliverUsage(string $batchKey, array $usage): UsageDeliveryResult
    {
        if (self::$events === 'unavailable') {
            throw new BillingUnavailable('Billing is down');
        }
        self::$usageBatches[] = $usage;
        $rejected = array_intersect_key(self::$rejectUsage, array_flip(array_map(static fn (BillableUsage $u): string => $u->eventId, $usage)));

        return new UsageDeliveryResult('batch-'.count(self::$usageBatches), count($usage) - count($rejected), 0, $rejected);
    }

    public function reconcile(string $syncKey, CarbonImmutable $asOf, array $resources): ReconciliationResult
    {
        self::$inventories[] = $resources;

        return new ReconciliationResult(['missing_in_cloudbill' => 0, 'missing_in_platform' => 1, 'status_mismatches' => 0], [['kind' => 'missing_in_platform', 'external_resource_id' => 'x']]);
    }

    public function declareResourceTypes(array $types): void
    {
        self::$calls[] = 'declare:'.count($types);
    }

    public function health(): BillingHealth
    {
        return new BillingHealth('ok', 'Connected as fake.', 'int-1');
    }

    public function subscribeWebhooks(string $url, array $eventTypes): array
    {
        self::$calls[] = "subscribe:{$url}";

        return ['id' => 'we-1', 'secret' => 'whsec_fake'];
    }

    public function customer(string $billingCustomerId): ?BillingCustomer
    {
        return self::$customers[$billingCustomerId] ?? null;
    }

    public function createCustomer(CustomerProfile $profile): BillingCustomer
    {
        self::$calls[] = "create_customer:{$profile->customerId}";

        return self::$customers['cb-'.substr($profile->customerId, 0, 8)] = new BillingCustomer('cb-'.substr($profile->customerId, 0, 8), $profile->displayName, 'active', [$profile->customerId]);
    }

    public function billingAccounts(string $billingCustomerId): array
    {
        return [new BillingAccountSummary('ba-1', 'Main', 'INR', 'active')];
    }

    public function offering(string $code): ?BillingOffering
    {
        return $code === 'missing' ? null : new BillingOffering($code, 'active', true);
    }

    public function enforcementDirectives(): array
    {
        return array_values(array_filter(self::$directives, static fn (EnforcementDirective $d): bool => $d->open()));
    }

    public function enforcementDirective(string $id): ?EnforcementDirective
    {
        return self::$directives[$id] ?? null;
    }

    public function acknowledgeEnforcement(EnforcementDirective $directive, string $result, string $message, \DateTimeInterface $occurredAt): void
    {
        if (self::$ackUnavailable) {
            throw new BillingUnavailable('Billing is down');
        }
        self::$acks[] = ['id' => $directive->id, 'result' => $result, 'message' => $message];
        $current = self::$directives[$directive->id] ?? $directive;
        $status = ['rejected' => 'failed'][$result] ?? $result;
        self::$directives[$directive->id] = new EnforcementDirective($current->id, $current->action, $current->scope, $status, $current->retryCount, $current->version + 1,
            $current->reasonCode, $current->reasonNote, $current->billingResourceId, $current->resourceType, $current->resourceExternalId,
            $current->billingAccountId, $current->customerExternalId, $current->approvedAt, $current->issuedAt);
    }

    public function invoices(string $billingAccountId, int $limit = 25): array
    {
        return array_values(array_filter(self::$invoices, static fn (InvoiceSummary $i): bool => $i->billingAccountId === $billingAccountId && $i->status !== 'draft'));
    }

    public function invoice(string $invoiceId): ?InvoiceSummary
    {
        foreach (self::$invoices as $invoice) {
            if ($invoice->id === $invoiceId) {
                return $invoice;
            }
        }

        return null;
    }

    public function invoicePdf(string $invoiceId): string
    {
        return "%PDF-1.4 fake {$invoiceId}";
    }

    public function wallet(string $billingAccountId): ?WalletSummary
    {
        return self::$wallet;
    }
}
