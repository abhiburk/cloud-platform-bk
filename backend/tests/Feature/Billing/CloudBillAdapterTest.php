<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Billing\Contracts\BillingPolicy;
use Modules\Billing\Contracts\Data\BillableUsage;
use Modules\Billing\Contracts\Data\BillingResourceEvent;
use Modules\Billing\Contracts\Data\InventoryEntry;
use Modules\Billing\Contracts\Data\PreauthorizationRequest;
use Modules\Billing\Contracts\Data\ResourceRegistration;
use Modules\Billing\Contracts\Exceptions\BillingRefused;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;
use Modules\Billing\Contracts\PreauthorizationMode;
use Modules\Billing\Domain\Models\BillingCustomerLink;
use Modules\Billing\Domain\Models\BillingSettings;
use Modules\Billing\Infrastructure\CloudBill\CloudBillBillingProvider;
use Tests\Support\Fixtures;

/*
| Contract tests for the CloudBill adapter (Phase 14). Requests are checked against CloudBill's integration contract
| v1 (INTEGRATION_CONTRACT_V1.md §3–§9) and responses use its documented examples.
*/

const CB = 'https://billing.example.test/api/v1';

function cloudbillAdapter(): CloudBillBillingProvider
{
    return new CloudBillBillingProvider;
}

function cbRegistration(string $resourceId, ?string $offering = 'compute.gp.small'): ResourceRegistration
{
    return new ResourceRegistration('reg-1', $resourceId, 'compute.instance', '0195aaaa-0000-7000-8000-000000000001', 'ord-1', BillingPolicy::Register,
        'compute', $offering, null, null, CarbonImmutable::parse('2026-11-20 09:00:00'));
}

function cbProblem(int $status, string $code, string $detail = 'Nope'): PromiseInterface
{
    return Http::response(['type' => 'about:blank', 'title' => 'Error', 'status' => $status, 'code' => $code, 'detail' => $detail, 'request_id' => 'r1'], $status, ['Content-Type' => 'application/problem+json']);
}

beforeEach(function (): void {
    BillingSettings::query()->create(['default_policy' => 'register', 'default_preauthorization_mode' => 'price_check',
        'cloudbill_url' => 'https://billing.example.test', 'cloudbill_api_key' => 'cbk_test_secret']);
});

it('stores the key encrypted and never exposes it', function (): void {
    $raw = DB::table('billing_settings')->value('cloudbill_api_key');
    expect($raw)->not->toContain('cbk_test_secret')
        ->and(BillingSettings::query()->first()->cloudbill_api_key)->toBe('cbk_test_secret')
        ->and(BillingSettings::query()->first()->toArray())->not->toHaveKey('cloudbill_api_key');
});

it('registers a resource with our opaque ids, a deterministic event id, the key and an idempotency key', function (): void {
    Http::fake([CB.'/resources' => Http::response(['data' => ['id' => '01a1f8', 'object' => 'billable_resource', 'status' => 'active', 'version' => 1]], 201)]);
    $id = '0195bbbb-0000-7000-8000-000000000002';

    expect(cloudbillAdapter()->registerResource(cbRegistration($id)))->toBe('01a1f8');
    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === CB.'/resources'
        && $r->hasHeader('Authorization', 'Bearer cbk_test_secret')
        && $r->header('Idempotency-Key')[0] === "register:{$id}"
        && $r['event_id'] === "register:{$id}"
        && $r['external_resource_type'] === 'compute.instance' && $r['external_resource_id'] === $id
        && $r['customer_reference'] === '0195aaaa-0000-7000-8000-000000000001'
        && $r['offering_reference'] === 'compute.gp.small' && $r['service_reference'] === 'compute'
        && $r['quantity'] === '1' && $r['started_at'] === '2026-11-20T09:00:00Z' && $r['metadata'] === ['order_id' => 'ord-1']);
});

it('adopts an existing billable resource instead of registering twice', function (): void {
    Http::fake([
        CB.'/resources' => cbProblem(409, 'resource_already_registered'),
        CB.'/resources?*' => Http::response(['data' => [['id' => '01existing', 'status' => 'active']], 'meta' => ['next_cursor' => null, 'has_more' => false]]),
    ]);
    expect(cloudbillAdapter()->registerResource(cbRegistration('0195bbbb-0000-7000-8000-000000000003')))->toBe('01existing');
    Http::assertSent(fn (Request $r) => $r->method() === 'GET' && str_contains(urldecode($r->url()), 'filter[external_resource_id]=0195bbbb-0000-7000-8000-000000000003'));
});

it('separates try-later from refused', function (): void {
    Http::fake([CB.'/resources' => Http::sequence()->push(['code' => 'server_error'], 503)->pushStatus(401)->push(['code' => 'validation_failed', 'detail' => 'Undeclared resource type'], 422)]);

    expect(fn () => cloudbillAdapter()->registerResource(cbRegistration('r1')))->toThrow(BillingUnavailable::class)
        ->and(fn () => cloudbillAdapter()->registerResource(cbRegistration('r1')))->toThrow(BillingUnavailable::class);   // rejected key: fixable, keep waiting
    try {
        cloudbillAdapter()->registerResource(cbRegistration('r1'));
        $this->fail('expected refusal');
    } catch (BillingRefused $refused) {
        expect($refused->reason)->toBe('validation_failed')->and($refused->getMessage())->toContain('Undeclared resource type');
    }
    expect(fn () => cloudbillAdapter()->registerResource(cbRegistration('r1', null)))->toThrow(BillingRefused::class, 'no billing offering code');
});

it('reports lifecycle changes by our reference with the time they happened', function (): void {
    Http::fake([CB.'/resource-events' => Http::response(['data' => ['id' => '01a1f8', 'status' => 'suspended']])]);
    cloudbillAdapter()->recordResourceEvent(new BillingResourceEvent('suspended:res-1:1763630400', 'suspended', 'compute.instance', 'res-1', CarbonImmutable::parse('2026-11-20 09:20:00')));

    Http::assertSent(fn (Request $r) => $r->url() === CB.'/resource-events' && $r->data() === [
        'event_id' => 'suspended:res-1:1763630400', 'type' => 'suspended', 'external_resource_type' => 'compute.instance',
        'external_resource_id' => 'res-1', 'occurred_at' => '2026-11-20T09:20:00Z',
    ]);
});

it('delivers usage in batches with decimal strings and corrections, and reads per-event outcomes', function (): void {
    Http::fake([CB.'/usage-batches' => Http::response(['data' => ['id' => 'batch-1', 'object' => 'usage_batch', 'events_accepted' => 1, 'events_duplicate' => 0, 'events_rejected' => 1,
        'errors' => [['index' => 1, 'event_id' => 'usage:b:v2', 'code' => 'unknown_meter', 'message' => 'Meter is not active']]]], 201)]);
    $at = CarbonImmutable::parse('2026-11-20 00:00:00');

    $result = cloudbillAdapter()->deliverUsage('usage-batch:abc', [
        new BillableUsage('usage:a:v1', 'vm.hours', '24', $at, 'compute.instance', 'res-1', null, ['unit' => 'hour']),
        new BillableUsage('usage:b:v2', 'vm.hours', '-1.5', $at, 'compute.instance', 'res-1', 'usage:b:v1', []),
    ]);

    expect($result->batchReference)->toBe('batch-1')->and($result->accepted)->toBe(1)->and($result->rejected)->toBe(['usage:b:v2' => 'unknown_meter: Meter is not active']);
    Http::assertSent(fn (Request $r) => $r['batch_key'] === 'usage-batch:abc'
        && $r['events'][0] === ['event_id' => 'usage:a:v1', 'meter' => 'vm.hours', 'quantity' => '24', 'occurred_at' => '2026-11-20T00:00:00Z',
            'resource' => ['type' => 'compute.instance', 'external_id' => 'res-1'], 'properties' => ['unit' => 'hour']]
        && $r['events'][1]['correction_of'] === 'usage:b:v1' && $r['events'][1]['quantity'] === '-1.5' && ! isset($r['events'][1]['properties']));
});

it('sends inventory snapshots and keeps the discrepancies billing found', function (): void {
    Http::fake([CB.'/resource-inventory-syncs' => Http::response(['data' => ['object' => 'resource_inventory_sync',
        'summary' => ['missing_in_cloudbill' => 0, 'missing_in_platform' => 1, 'status_mismatches' => 0, 'quantity_mismatches' => 0],
        'discrepancies' => [['kind' => 'missing_in_platform', 'external_resource_id' => 'R-9']]]], 201)]);

    $result = cloudbillAdapter()->reconcile('inventory:t:1763632500', CarbonImmutable::parse('2026-11-20 09:55:00'), [new InventoryEntry('compute.instance', 'res-1', 'active')]);

    expect($result->summary['missing_in_platform'])->toBe(1)->and($result->discrepancies[0]['kind'])->toBe('missing_in_platform');
    Http::assertSent(fn (Request $r) => $r['sync_key'] === 'inventory:t:1763632500' && $r['as_of'] === '2026-11-20T09:55:00Z'
        && $r['resources'] === [['external_resource_type' => 'compute.instance', 'external_resource_id' => 'res-1', 'status' => 'active']]);
});

it('preauthorises by asking billing, never by computing: credit status and price availability', function (): void {
    $customer = Fixtures::customer($this->tenant, 'Globex');
    BillingCustomerLink::query()->create(['customer_id' => $customer->id, 'cloudbill_customer_id' => 'cb-1', 'billing_account_id' => 'ba-1', 'source' => 'linked']);
    Http::fake([
        CB.'/billing-accounts/ba-1/credit' => Http::sequence()->push(['data' => ['object' => 'credit_status', 'over_limit' => true]])->push(['data' => ['over_limit' => false]]),
        CB.'/pricing/quotes' => Http::sequence()->push(['code' => 'price_not_available', 'detail' => 'No price for this customer'], 422)->push(['data' => ['object' => 'price_quote']]),
    ]);
    $ask = fn (PreauthorizationMode $mode) => cloudbillAdapter()->preauthorize(new PreauthorizationRequest('ord-9', $customer->id, $mode, 'compute', 'compute.gp.small', []));

    expect($ask(PreauthorizationMode::CreditCheck)->approved)->toBeFalse()
        ->and($ask(PreauthorizationMode::CreditCheck)->approved)->toBeTrue()
        ->and($ask(PreauthorizationMode::PriceCheck)->reason)->toContain('No price')
        ->and($ask(PreauthorizationMode::PriceCheck)->approved)->toBeTrue();
    Http::assertSent(fn (Request $r) => $r->url() === CB.'/pricing/quotes' && $r['customer_id'] === 'cb-1' && $r['items'] === [['offering' => 'compute.gp.small', 'quantity' => '1']]);

    // An unlinked customer is refused with the reason, not guessed.
    expect(cloudbillAdapter()->preauthorize(new PreauthorizationRequest('ord-10', Fixtures::customer($this->tenant, 'Initech')->id, PreauthorizationMode::PriceCheck, null, 'x', []))->reason)->toContain('not linked');
});

it('checks health through who-am-I and the integration health', function (): void {
    Http::fake([
        CB.'/me' => Http::sequence()->push(['data' => ['object' => 'integration_principal', 'integration' => ['id' => 'int-7', 'name' => 'Main CMP']]])->push(['code' => 'unauthenticated'], 401),
        CB.'/integrations/int-7/health' => Http::response(['data' => ['object' => 'integration_health', 'status' => 'degraded', 'signals' => [['area' => 'webhooks', 'message' => '2 dead deliveries']]]]),
    ]);
    $health = cloudbillAdapter()->health();
    expect($health->status)->toBe('degraded')->and($health->integrationId)->toBe('int-7')->and($health->message)->toContain('Main CMP')->toContain('2 dead deliveries');

    expect(cloudbillAdapter()->health()->status)->toBe('unreachable');   // key revoked
});

it('works the same against a bundled CloudBill: only the address differs', function (): void {
    BillingSettings::query()->update(['cloudbill_url' => 'http://cloudbill-app:8080/api/v1/']);
    Http::fake(['http://cloudbill-app:8080/api/v1/resource-events' => Http::response(['data' => []])]);
    cloudbillAdapter()->recordResourceEvent(new BillingResourceEvent('terminated:res-1', 'terminated', 'compute.instance', 'res-1', CarbonImmutable::now()));
    Http::assertSentCount(1);
});
