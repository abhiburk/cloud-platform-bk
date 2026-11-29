<?php

declare(strict_types=1);

namespace Modules\Billing\Application;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Billing\Contracts\BillingDirectory;
use Modules\Billing\Contracts\BillingProvider;
use Modules\Billing\Contracts\Data\BillingHealth;
use Modules\Billing\Contracts\Data\BillingOffering;
use Modules\Billing\Contracts\Data\CustomerProfile;
use Modules\Billing\Contracts\Exceptions\BillingRefused;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;
use Modules\Billing\Domain\Models\BillingCustomerLink;
use Modules\Billing\Domain\Models\BillingRegistration;
use Modules\Billing\Domain\Models\BillingSettings;
use Modules\Platform\Contracts\PortalUrls;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\ProviderConnections\Contracts\Data\UsageMeter;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;
use Modules\Shared\Infrastructure\Outbox\Outbox;

/**
 * Setting up the billing integration (Phase 14): connection, webhooks, explicit customer links, meter codes and
 * offering checks. Secrets are stored encrypted and never audited or shown again.
 */
final readonly class BillingIntegration
{
    private const CODE = '/^[a-z0-9][a-z0-9._-]{0,99}$/';

    /** Events the CMP acts on; others are not subscribed. */
    public const WEBHOOK_EVENTS = ['resource.*', 'enforcement.*', 'notification.requested', 'billing_account.readiness_changed', 'billing_account.postpaid_approved', 'billing_account.postpaid_rejected'];

    public function __construct(
        private BillingProvider $provider,
        private BillingDirectory $directory,
        private Audit $audit,
        private Outbox $outbox,
        private PortalUrls $urls,
    ) {}

    /** Saves the connection (a blank key or secret keeps the stored one), checks it and declares resource types. */
    public function connect(string $url, ?string $apiKey, ?string $webhookSecret, ?Authenticatable $actor): BillingHealth
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false || ! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            throw ValidationException::withMessages(['cloudbill_url' => 'Enter the CloudBill address, e.g. https://billing.example.com.']);
        }
        if ($apiKey !== null && $apiKey !== '' && ! str_starts_with($apiKey, 'cbk_')) {
            throw ValidationException::withMessages(['cloudbill_api_key' => 'CloudBill integration keys start with cbk_.']);
        }
        $settings = $this->settings();
        $settings->cloudbill_url = rtrim($url, '/');
        if (filled($apiKey)) {
            $settings->cloudbill_api_key = $apiKey;
        }
        if (filled($webhookSecret)) {
            $settings->webhook_secret = $webhookSecret;
        }
        $settings->save();
        $this->audit->record('billing.connection_saved', $settings, ['cloudbill_url' => $settings->cloudbill_url, 'api_key_changed' => filled($apiKey), 'webhook_secret_changed' => filled($webhookSecret)], $actor);

        $health = $this->checkHealth();
        if ($health->integrationId !== null) {
            try {
                $this->provider->declareResourceTypes(self::resourceTypes());
                $settings->refresh()->forceFill(['resource_types_declared_at' => Date::now()])->save();
            } catch (BillingUnavailable|BillingRefused $exception) {
                return new BillingHealth('degraded', "Connected, but resource types could not be declared: {$exception->getMessage()}", $health->integrationId);
            }
        }

        return $health;
    }

    public function checkHealth(): BillingHealth
    {
        $health = $this->provider->health();
        $this->settings()->forceFill([
            'health_status' => $health->status, 'health_message' => mb_substr($health->message, 0, 990), 'health_checked_at' => Date::now(),
            'integration_id' => $health->integrationId ?? $this->settings()->integration_id,
        ])->save();

        return $health;
    }

    /** Creates CloudBill's webhook endpoint for this tenant's domain and stores the signing secret. */
    public function subscribeWebhooks(?Authenticatable $actor): string
    {
        $url = $this->urls->to('/webhooks/cloudbill');
        $endpoint = $this->provider->subscribeWebhooks($url, self::WEBHOOK_EVENTS);
        if ($endpoint['secret'] === null) {
            throw new BillingRefused('CloudBill already has this endpoint and shows its secret only once. Rotate the secret in CloudBill and paste it into the connection settings.');
        }
        $this->settings()->forceFill(['webhook_endpoint_id' => $endpoint['id'], 'webhook_secret' => $endpoint['secret']])->save();
        $this->audit->record('billing.webhooks_subscribed', $this->settings(), ['url' => $url, 'endpoint_id' => $endpoint['id']], $actor);

        return $url;
    }

    /** @param  array<string, string|null>  $codes  CMP meter => billing meter code (blank = not billed) */
    public function saveMeterCodes(array $codes, ?Authenticatable $actor): void
    {
        $clean = [];
        foreach ($codes as $meter => $code) {
            if (UsageMeter::tryFrom($meter) === null || $code === null || trim($code) === '') {
                continue;
            }
            if (preg_match(self::CODE, trim($code)) !== 1) {
                throw ValidationException::withMessages(["meter_codes.{$meter}" => 'Use lowercase letters, digits, dots, dashes or underscores.']);
            }
            $clean[$meter] = trim($code);
        }
        $this->settings()->forceFill(['meter_codes' => $clean])->save();
        $this->audit->record('billing.meter_codes_saved', $this->settings(), ['meter_codes' => $clean], $actor);
    }

    /** Links a CMP customer to an existing billing customer, verified to exist there. */
    public function linkCustomer(string $customerId, string $billingCustomerId, ?string $billingAccountId, ?Authenticatable $actor): BillingCustomerLink
    {
        $remote = $this->directory->customer(trim($billingCustomerId))
            ?? throw ValidationException::withMessages(['cloudbill_customer_id' => 'CloudBill has no customer with this id.']);
        if (BillingCustomerLink::query()->where('cloudbill_customer_id', $remote->id)->where('customer_id', '!=', $customerId)->exists()) {
            throw ValidationException::withMessages(['cloudbill_customer_id' => 'This CloudBill customer is already linked to another customer.']);
        }

        return $this->saveLink($customerId, $remote->id, $remote->externalReferences[0] ?? null, $billingAccountId, 'linked', $actor);
    }

    public function createCustomer(CustomerProfile $profile, ?Authenticatable $actor): BillingCustomerLink
    {
        $remote = $this->directory->createCustomer($profile);

        return $this->saveLink($profile->customerId, $remote->id, $profile->customerId, null, 'created', $actor);
    }

    public function setBillingAccount(string $customerId, ?string $billingAccountId, ?Authenticatable $actor): void
    {
        $link = BillingCustomerLink::query()->where('customer_id', $customerId)->firstOrFail();
        if ($billingAccountId !== null && ! in_array($billingAccountId, array_map(static fn ($a) => $a->id, $this->directory->billingAccounts($link->cloudbill_customer_id)), true)) {
            throw ValidationException::withMessages(['billing_account_id' => 'This billing account does not belong to the linked CloudBill customer.']);
        }
        $link->forceFill(['billing_account_id' => $billingAccountId])->save();
        $this->audit->recordFor('customer', $customerId, 'billing.account_selected', ['billing_account_id' => $billingAccountId], $actor);
    }

    public function unlinkCustomer(string $customerId, ?Authenticatable $actor): void
    {
        if (BillingRegistration::query()->where('customer_id', $customerId)->where('status', 'registered')->exists()) {
            throw ValidationException::withMessages(['customer' => 'Resources of this customer are registered with billing; the link must stay.']);
        }
        BillingCustomerLink::query()->where('customer_id', $customerId)->delete();
        $this->audit->recordFor('customer', $customerId, 'billing.customer_unlinked', [], $actor);
    }

    public function checkOffering(string $code): ?BillingOffering
    {
        return $this->directory->offering($code);
    }

    /** @return array<string, string> */
    public static function resourceTypes(): array
    {
        $types = [];
        foreach (ResourceType::cases() as $type) {
            $types[$type->value] = ucfirst(str_replace(['.', '_'], ' ', $type->value));
        }

        return $types;
    }

    /** Link made by self-service onboarding (POST /billing-setups created the billing customer and its default account). */
    public function linkFromOnboarding(string $customerId, string $billingCustomerId, string $externalId, string $billingAccountId, ?Authenticatable $actor): BillingCustomerLink
    {
        return $this->saveLink($customerId, $billingCustomerId, $externalId, $billingAccountId, 'onboarding', $actor);
    }

    private function saveLink(string $customerId, string $billingCustomerId, ?string $externalId, ?string $billingAccountId, string $source, ?Authenticatable $actor): BillingCustomerLink
    {
        $link = DB::transaction(function () use ($customerId, $billingCustomerId, $externalId, $billingAccountId, $source): BillingCustomerLink {
            $link = BillingCustomerLink::query()->updateOrCreate(['customer_id' => $customerId], [
                'cloudbill_customer_id' => $billingCustomerId, 'cloudbill_external_id' => $externalId, 'billing_account_id' => $billingAccountId, 'source' => $source,
            ]);
            // Registrations that waited for this link go out now.
            foreach (Scalar::strings(BillingRegistration::query()->where('customer_id', $customerId)->where('status', 'pending')->pluck('id')) as $id) {
                $this->outbox->record('billing.register_resource', 'billing_registration', (string) $id, "register:{$id}:link:{$link->id}", ['registration_id' => $id]);
            }

            return $link;
        });
        $this->audit->recordFor('customer', $customerId, "billing.customer_{$source}", ['cloudbill_customer_id' => $billingCustomerId], $actor);

        return $link;
    }

    private function settings(): BillingSettings
    {
        return BillingSettings::query()->first() ?? new BillingSettings;
    }
}
