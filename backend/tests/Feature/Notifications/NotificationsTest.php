<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Billing\Domain\Models\BillingCustomerLink;
use Modules\Billing\Domain\Models\BillingSettings;
use Modules\Billing\Infrastructure\CloudBill\CloudBillSignature;
use Modules\Notifications\Application\Announcements;
use Modules\Notifications\Application\EmailTemplates;
use Modules\Notifications\Domain\Models\Announcement;
use Modules\Notifications\Domain\Models\PortalNotification;
use Modules\Notifications\Domain\TemplateRenderer;
use Modules\Platform\Application\BrandingService;
use Modules\Shared\Contracts\CustomerNotifier;
use Modules\Shared\Contracts\TemplatedMail;
use Modules\Shared\Infrastructure\Mail\EmailDelivery;
use Modules\Shared\Infrastructure\Mail\RenderedMessage;
use Modules\Usage\Application\UsageAlerts;
use Tests\Support\Fixtures;
use Tests\Support\ProviderFixtures;

/*
| Customer notifications and email templates (Phase 17): safe rendering of tenant templates, preferences per
| category, delivery tracking through the outbox, usage alerts, announcements, billing's notices relayed in brand.
*/

function templates(): EmailTemplates
{
    return app(EmailTemplates::class);
}

/** Delivers queued email and returns what was sent. */
function sentMail(): Collection
{
    test()->artisan('cloud-platform:outbox:relay')->assertSuccessful();

    return Mail::sent(RenderedMessage::class);
}

beforeEach(function (): void {
    Mail::fake();
    config(['mail.from.address' => 'noreply@mail.example.com', 'cloud-platform.portal.scheme' => 'https']);
    $this->customer = Fixtures::customer($this->tenant, 'Globex');
    $this->owner = Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_owner'], ['email' => 'owner@globex.example', 'name' => 'Olu']);
});

it('renders only approved variables, escapes every value and strips anything executable', function (): void {
    $clean = TemplateRenderer::clean('Hi {{ name }}', '<p onclick="x()">Hello {{ name }}</p><script>alert(1)</script><style>p{}</style><a href="{{ action_url }}">Go</a><a href="javascript:alert(1)">bad</a><img src="http://x/t.png">',
        ['name' => 'Name', 'action_url' => 'Link']);
    expect($clean['html'])->not->toContain('<script')->not->toContain('onclick')->not->toContain('<style')->not->toContain('javascript:')->not->toContain('http://x/t.png')
        ->toContain('href="{{ action_url }}"');

    $out = TemplateRenderer::render($clean['subject'], $clean['html'], ['name' => '<b onmouseover=x>Eve</b>', 'action_url' => 'https://portal.example/reset?a=1&b=2']);
    expect($out['html'])->toContain('&lt;b onmouseover=x&gt;Eve&lt;/b&gt;')->toContain('href="https://portal.example/reset?a=1&amp;b=2"')
        ->and($out['subject'])->toBe('Hi <b onmouseover=x>Eve</b>')    // subject is plain text, never HTML
        ->and($out['text'])->toContain('Go (https://portal.example/reset?a=1&b=2)');

    foreach (['{{ secret }}', '{{ name.first }}', '{{ name|raw }}', '{!! name !!}', '{% if %}', '<?php echo 1; ?>', '@php echo 1; @endphp {{ x }}'] as $bad) {
        expect(fn () => TemplateRenderer::clean('s', "<p>{$bad}</p>", ['name' => 'Name']))->toThrow(ValidationException::class);
    }
});

it('sends the tenant\'s own version in its branding, from an allowed sender, and records the delivery', function (): void {
    app(BrandingService::class)->save(['portal_name' => 'Nimbus', 'base_color' => 'neutral', 'primary_color' => '#1d4ed8', 'radius' => 'medium', 'font' => 'default',
        'theme_mode' => 'system', 'login_variant' => 'login-02', 'support_email' => 'help@nimbus.example', 'legal_name' => 'Nimbus Hosting Pvt Ltd'], null);
    templates()->save('order.provisioned', ['subject' => 'Ready: {{ order_name }}', 'html_body' => '<p>Dear {{ name }}, {{ order_name }} is live.</p>',
        'sender_name' => 'Nimbus Ops', 'sender_email' => 'ops@mail.example.com'], null);
    expect(fn () => templates()->save('order.provisioned', ['subject' => 's', 'html_body' => '<p>x</p>', 'sender_email' => 'ceo@bank.example'], null))
        ->toThrow(ValidationException::class, 'domain');

    $id = app(TemplatedMail::class)->send('order.provisioned', 'owner@globex.example', ['name' => 'Olu', 'order_name' => 'web-1', 'action_url' => 'https://x/o/1'], null, $this->customer->id);
    $delivery = EmailDelivery::query()->findOrFail($id);
    expect($delivery->status)->toBe('queued');

    $mail = sentMail()->last();
    $html = $mail->render();
    expect($mail->envelope()->subject)->toBe('Ready: web-1')
        ->and($mail->envelope()->from->address)->toBe('ops@mail.example.com')
        ->and($mail->envelope()->from->name)->toBe('Nimbus Ops')
        ->and($mail->envelope()->replyTo[0]->address)->toBe('help@nimbus.example')
        ->and($html)->toContain('Dear Olu, web-1 is live.')->toContain('Nimbus Hosting Pvt Ltd')->toContain('#1d4ed8')
        ->and($delivery->refresh()->status)->toBe('sent')->and($delivery->attempts)->toBe(1)->and($delivery->category)->toBe('orders');
});

it('lets tenants disable optional emails but never account and security emails, and reset to the default', function (): void {
    templates()->save('order.failed', ['enabled' => false, 'subject' => 'x', 'html_body' => '<p>x</p>'], null);
    expect(app(TemplatedMail::class)->send('order.failed', 'a@b.example', []))->toBeNull();

    templates()->save('account.password_reset', ['enabled' => false, 'subject' => 'Reset', 'html_body' => '<p>{{ action_url }}</p>'], null);
    expect(app(TemplatedMail::class)->send('account.password_reset', 'a@b.example', ['action_url' => 'https://x']))->not->toBeNull();

    templates()->reset('order.failed', null);
    expect(templates()->get('order.failed')['customised'])->toBeFalse()->and(app(TemplatedMail::class)->send('order.failed', 'a@b.example', []))->not->toBeNull();
});

it('previews with sample values and sends a test to the staff member', function (): void {
    $preview = templates()->preview('usage.alert', 'Alert {{ meter }}', '<p>{{ total }} {{ unit }}</p>');
    expect($preview['subject'])->toBe('Alert Running time')->and($preview['html'])->toContain('742 hours');
    expect(templates()->test('usage.alert', 'staff@acme.example', null))->not->toBeNull();
    expect(sentMail()->last()->envelope()->subject)->toContain('Usage alert');
});

it('respects each user\'s channels per category, except account and security', function (): void {
    $this->actingAs($this->owner, 'portal')->putJson('/api/v1/me/notification-preferences', ['preferences' => [
        ['category' => 'orders', 'portal' => true, 'email' => false],
        ['category' => 'lifecycle', 'portal' => false, 'email' => true],
        ['category' => 'account', 'portal' => false, 'email' => false],
    ]])->assertOk()->assertJsonPath('data.0.category', 'account')->assertJsonPath('data.0.email', true);

    $notifier = app(CustomerNotifier::class);
    $notifier->notify($this->customer->id, 'order.completed', 'web-1 is ready', null, '/orders/1', 'orders.view', 'order.provisioned', ['order_name' => 'web-1']);
    $notifier->notify($this->customer->id, 'resource.suspended', 'web-1 was suspended', null, '/resources/1', 'customer.view', 'resource.lifecycle', ['resource_name' => 'web-1', 'event' => 'suspended']);

    expect(PortalNotification::query()->pluck('kind')->all())->toBe(['order.completed'])
        ->and(EmailDelivery::query()->pluck('template')->all())->toBe(['resource.lifecycle']);
});

it('alerts a customer once a month when usage passes its threshold', function (): void {
    Date::setTestNow('2026-11-20 10:00:00');
    $this->actingAs($this->owner, 'portal')->postJson("/api/v1/customers/{$this->customer->id}/usage-alerts", ['meter' => 'compute.instance.running', 'threshold' => '100'])->assertCreated();
    $member = Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_member'], ['email' => 'm@globex.example']);
    $this->app['auth']->forgetGuards();
    $this->actingAs($member, 'portal')->postJson("/api/v1/customers/{$this->customer->id}/usage-alerts", ['meter' => 'compute.instance.running', 'threshold' => '1'])->assertForbidden();

    ProviderFixtures::install();
    $connection = ProviderFixtures::connection($this->tenant, 'U', 'https://u.fake.test/api');
    $run = (string) Str::uuid7();
    DB::table('usage_collection_runs')->insert(['id' => $run, 'tenant_id' => $this->tenant->id, 'connection_id' => $connection->id, 'trigger' => 'manual', 'status' => 'succeeded',
        'window_from' => '2026-11-01', 'window_to' => '2026-11-20', 'started_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $usage = function (string $day, string $quantity) use ($connection, $run): void {
        $raw = (string) Str::uuid7();
        DB::table('usage_raw_records')->insert(['id' => $raw, 'tenant_id' => $this->tenant->id, 'connection_id' => $connection->id, 'run_id' => $run, 'source_key' => hash('sha256', $raw), 'payload' => '{}', 'received_at' => now()]);
        DB::table('usage_records')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $this->tenant->id, 'connection_id' => $connection->id, 'raw_record_id' => $raw,
            'identity_key' => hash('sha256', $day), 'version' => 1, 'status' => 'current', 'event_id' => "usage:{$day}", 'provider_resource_id' => 'vm1', 'customer_id' => $this->customer->id,
            'meter' => 'compute.instance.running', 'unit' => 'hour', 'quantity' => $quantity, 'period_start' => "{$day} 00:00:00", 'period_end' => "{$day} 23:59:59",
            'delivery_status' => 'held', 'collected_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    };
    $usage('2026-11-10', '60');
    expect(app(UsageAlerts::class)->evaluate())->toBe(0);
    $usage('2026-11-11', '48');
    expect(app(UsageAlerts::class)->evaluate())->toBe(1)->and(app(UsageAlerts::class)->evaluate())->toBe(0);
    expect(PortalNotification::query()->where('kind', 'usage.alert')->where('portal_user_id', $this->owner->id)->sole()->body)->toContain('108 hour');
});

it('sends announcements once, to the chosen customers only', function (): void {
    $other = Fixtures::customer($this->tenant, 'Initech');
    Fixtures::portalUser($this->tenant, [$other->id => 'customer_owner'], ['email' => 'owner@initech.example']);
    $announcement = Announcement::query()->create(['title' => 'Maintenance on 5 Dec', 'message' => 'Short network maintenance at 02:00 IST.', 'audience' => 'customers',
        'customer_ids' => [$this->customer->id], 'send_email' => true, 'status' => 'draft']);

    app(Announcements::class)->send($announcement, null);
    app(Announcements::class)->send($announcement->refresh(), null);

    expect($announcement->refresh()->status)->toBe('sent')->and($announcement->recipients)->toBe(1)
        ->and(PortalNotification::query()->where('kind', 'announcement')->count())->toBe(1)
        ->and(EmailDelivery::query()->where('template', 'announcement')->pluck('recipient')->all())->toBe(['owner@globex.example']);
});

it('delivers billing\'s own notices unchanged in the tenant\'s branding, only for linked billing accounts', function (): void {
    BillingSettings::query()->create(['default_policy' => 'none', 'default_preauthorization_mode' => 'price_check', 'webhook_secret' => 'whsec_test']);
    BillingCustomerLink::query()->create(['customer_id' => $this->customer->id, 'cloudbill_customer_id' => 'cb-1', 'billing_account_id' => 'ba-1', 'source' => 'linked']);
    $send = function (string $id, array $object): void {
        $raw = json_encode(['id' => $id, 'type' => 'notification.requested', 'data' => ['object' => $object]], JSON_THROW_ON_ERROR);
        $this->call('POST', 'https://'.Fixtures::HOST.'/webhooks/cloudbill', [], [], [], ['HTTP_CLOUDBILL_SIGNATURE' => CloudBillSignature::sign($raw, 'whsec_test', now()->getTimestamp()),
            'HTTP_CLOUDBILL_EVENT_ID' => $id, 'HTTP_CLOUDBILL_EVENT_TYPE' => 'notification.requested', 'CONTENT_TYPE' => 'application/json'], $raw)->assertOk();
    };
    $notice = ['channel' => 'email', 'template_key' => 'invoice.issued', 'billing_account_id' => 'ba-1', 'recipient' => 'accounts@globex.example',
        'subject' => 'Invoice INV/26-27/00007 is ready', 'body' => "Amount due: 1180.00 INR\n<script>x</script>"];

    $send('evt-1', $notice);
    $send('evt-2', ['billing_account_id' => 'ba-unknown'] + $notice);
    $send('evt-3', ['channel' => 'sms'] + $notice);

    $delivery = EmailDelivery::query()->sole();
    expect($delivery->template)->toBe('relay:billing:invoice.issued')->and($delivery->category)->toBe('billing')->and($delivery->recipient)->toBe('accounts@globex.example');
    $html = sentMail()->last()->render();
    expect($html)->toContain('Amount due: 1180.00 INR')->toContain('&lt;script&gt;')->not->toContain('<script>x');
});

it('lets staff with notification rights manage templates, deliveries and announcements', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'owner'), 'staff');
    $this->get('/admin/email-templates')->assertOk()->assertSee('Password reset')->assertSee('Usage alert');
    $this->get('/admin/email-deliveries')->assertOk();
    $this->get('/admin/announcements')->assertOk();
});

it('keeps notification settings away from other staff', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'operator'), 'staff')->get('/admin/email-templates')->assertForbidden();
});
