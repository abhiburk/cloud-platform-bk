<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Modules\Helpdesk\Application\SlaMonitor;
use Modules\Helpdesk\Application\Tickets;
use Modules\Helpdesk\Domain\BusinessHours;
use Modules\Helpdesk\Domain\Models\Department;
use Modules\Helpdesk\Domain\Models\HelpdeskSettings;
use Modules\Helpdesk\Domain\Models\KbArticle;
use Modules\Helpdesk\Domain\Models\SlaPolicy;
use Modules\Helpdesk\Domain\Models\Ticket;
use Modules\Helpdesk\Domain\Models\TicketCategory;
use Modules\Helpdesk\Domain\Models\TicketEvent;
use Modules\Inventory\Domain\Models\Resource;
use Modules\Notifications\Domain\Models\PortalNotification;
use Modules\Shared\Infrastructure\Mail\EmailDelivery;
use Tests\Support\Fixtures;
use Tests\Support\ProviderFixtures;

/*
| Native ticketing (Phase 18): customers raise and follow tickets, staff manage them; internal notes and staff-only
| history never reach customers; attachments validated and access-checked; SLA targets, escalation, knowledge base.
*/

function pngUpload(string $name = 'screen.png'): UploadedFile
{
    $image = new Imagick;
    $image->newImage(8, 8, new ImagickPixel('red'));
    $image->setImageFormat('png');
    $path = tempnam(sys_get_temp_dir(), 'att');
    file_put_contents($path, $image->getImageBlob());

    return new UploadedFile($path, $name, 'image/png', null, true);
}

function fakeUpload(string $name, string $content, string $mime): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'att');
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, $mime, null, true);
}

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('local');
    Date::setTestNow('2026-11-28 10:00:00'); // a Saturday
    HelpdeskSettings::query()->create(['timezone' => 'UTC', 'business_days' => [1, 2, 3, 4, 5], 'business_start' => '09:00', 'business_end' => '18:00', 'reopen_days' => 7, 'auto_close_days' => 5]);
    $this->department = Department::query()->create(['name' => 'Technical', 'email' => 'tech@provider.example', 'active' => true]);
    $this->category = TicketCategory::query()->create(['name' => 'Server problem', 'department_id' => $this->department->id, 'active' => true]);
    SlaPolicy::query()->create(['name' => 'High', 'priority' => 'high', 'first_response_minutes' => 60, 'resolution_minutes' => 480, 'business_hours' => true, 'escalate_priority' => true]);
    $this->customer = Fixtures::customer($this->tenant, 'Globex');
    $this->member = Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_member'], ['email' => 'm@globex.example', 'name' => 'Mira']);
    $this->agent = Fixtures::staff($this->tenant, 'support_agent', ['name' => 'Sam Agent', 'email' => 'sam@provider.example']);
});

function openTicket(array $with = [], array $files = []): Ticket
{
    $response = test()->actingAs(test()->member, 'portal')->post('/api/v1/customers/'.test()->customer->id.'/tickets', $with + [
        'subject' => 'Server unreachable', 'body' => 'web-1 does not answer since 09:00.', 'category_id' => test()->category->id, 'priority' => 'high', 'attachments' => $files,
    ], ['Accept' => 'application/json']);
    $response->assertCreated();

    return Ticket::query()->findOrFail($response->json('data.id'));
}

it('opens a ticket routed by category, with SLA targets in business hours, and tells customer and staff', function (): void {
    $ticket = openTicket([], [pngUpload()]);

    expect($ticket->number)->toBe(1)->and($ticket->status)->toBe('open')->and($ticket->department_id)->toBe($this->department->id)
        ->and($ticket->first_response_due_at->toIso8601ZuluString())->toBe('2026-11-30T10:00:00Z')    // Monday 09:00 + 60 working minutes
        ->and($ticket->resolution_due_at->toIso8601ZuluString())->toBe('2026-11-30T17:00:00Z')
        ->and($ticket->attachments()->count())->toBe(1)
        ->and(PortalNotification::query()->where('kind', 'ticket.created')->exists())->toBeTrue()
        ->and(EmailDelivery::query()->pluck('template')->sort()->values()->all())->toBe(['relay:helpdesk', 'ticket.created'])
        ->and(EmailDelivery::query()->where('template', 'relay:helpdesk')->value('recipient'))->toBe('tech@provider.example');
    expect(openTicket(['subject' => 'Second'])->number)->toBe(2);
});

it('validates attachments by content and links only the customer\'s own resources', function (): void {
    $post = fn (array $files, array $with = []) => $this->actingAs($this->member, 'portal')->post("/api/v1/customers/{$this->customer->id}/tickets",
        $with + ['subject' => 'x', 'body' => 'y', 'attachments' => $files], ['Accept' => 'application/json']);

    $post([fakeUpload('photo.png', '<html><script>alert(1)</script></html>', 'image/png')])->assertUnprocessable();
    $post([fakeUpload('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>', 'image/svg+xml')])->assertUnprocessable();
    $post([fakeUpload('tool.exe', "MZ\x90\x00binary", 'application/octet-stream')])->assertUnprocessable();
    $post(array_map(fn () => pngUpload(), range(1, 6)))->assertUnprocessable();
    $post([fakeUpload('server.log', "line 1\nline 2\n", 'text/plain')])->assertCreated();

    $other = Fixtures::customer($this->tenant, 'Initech');
    ProviderFixtures::install();
    $connection = ProviderFixtures::connection($this->tenant, 'H', 'https://h.fake.test/api');
    $foreign = Resource::query()->create(['connection_id' => $connection->id, 'type' => 'compute.instance', 'external_id' => 'x1', 'name' => 'not-yours', 'lifecycle_state' => 'running',
        'customer_id' => $other->id, 'management_state' => 'managed', 'billing_mode' => 'pending_decision', 'observed_at' => now()]);
    $post([], ['resource_ids' => [$foreign->id]])->assertUnprocessable();
});

it('never shows internal notes, staff-only history or internal attachments to customers', function (): void {
    $ticket = openTicket();
    $tickets = app(Tickets::class);
    $tickets->staffReply($ticket, $this->agent, 'Customer is on the old plan, careful.', true, [pngUpload('internal.png')]);
    $tickets->update($ticket, $this->agent, $this->department->id, $this->agent->id, 'high', 'awaiting_staff');
    $tickets->staffReply($ticket, $this->agent, 'We restarted the host. Please try again.', false);
    $internal = $ticket->attachments()->where('filename', 'internal.png')->sole();

    $response = $this->actingAs($this->member, 'portal')->getJson("/api/v1/tickets/{$ticket->id}")->assertOk();
    $json = json_encode($response->json(), JSON_THROW_ON_ERROR);
    expect($json)->not->toContain('old plan')->not->toContain('internal.png')->not->toContain('Sam Agent assigned')
        ->and(collect($response->json('data.history'))->pluck('kind')->all())->not->toContain('assigned')
        ->and($response->json('data.messages'))->toHaveCount(2)
        ->and($response->json('data.messages.1.from_support'))->toBeTrue();
    $this->get("/api/v1/tickets/{$ticket->id}/attachments/{$internal->id}")->assertNotFound();
});

it('keeps tickets within the customer: other customers see nothing', function (): void {
    $ticket = openTicket([], [pngUpload()]);
    $stranger = Fixtures::portalUser($this->tenant, [Fixtures::customer($this->tenant, 'Initech')->id => 'customer_owner'], ['email' => 's@initech.example']);
    $this->app['auth']->forgetGuards();
    $this->actingAs($stranger, 'portal');

    $this->getJson("/api/v1/tickets/{$ticket->id}")->assertNotFound();
    $this->getJson("/api/v1/customers/{$this->customer->id}/tickets")->assertNotFound();
    $this->postJson("/api/v1/tickets/{$ticket->id}/replies", ['body' => 'hi'])->assertNotFound();
    $this->get("/api/v1/tickets/{$ticket->id}/attachments/".$ticket->attachments()->value('id'))->assertNotFound();
});

it('follows the status flow, notifies on replies and resolution, and reopens only within the window', function (): void {
    $ticket = openTicket();
    $tickets = app(Tickets::class);

    $tickets->staffReply($ticket, $this->agent, 'Can you send the error?', false);
    expect($ticket->refresh()->status)->toBe('awaiting_customer')->and($ticket->first_responded_at)->not->toBeNull()
        ->and(EmailDelivery::query()->where('template', 'ticket.replied')->exists())->toBeTrue();

    $this->actingAs($this->member, 'portal')->post("/api/v1/tickets/{$ticket->id}/replies", ['body' => 'Error 502', 'attachments' => [pngUpload()]], ['Accept' => 'application/json'])->assertCreated();
    expect($ticket->refresh()->status)->toBe('awaiting_staff');

    $tickets->resolve($ticket, $this->agent, true);
    expect($ticket->refresh()->status)->toBe('resolved')->and(EmailDelivery::query()->where('template', 'ticket.resolved')->exists())->toBeTrue();

    $this->postJson("/api/v1/tickets/{$ticket->id}/reopen")->assertOk()->assertJsonPath('data.status', 'awaiting_staff');

    $tickets->update($ticket->refresh(), $this->agent, $this->department->id, null, 'high', 'closed');
    Date::setTestNow(Date::now()->addDays(8));
    $this->postJson("/api/v1/tickets/{$ticket->id}/reopen")->assertUnprocessable();
    $this->postJson("/api/v1/tickets/{$ticket->id}/replies", ['body' => 'still broken'])->assertUnprocessable();
    expect(TicketEvent::query()->where('ticket_id', $ticket->id)->where('kind', 'status')->count())->toBeGreaterThanOrEqual(5);
});

it('marks missed SLA targets, escalates once, and closes long-resolved tickets', function (): void {
    $ticket = openTicket();
    Date::setTestNow('2026-11-30 10:30:00');            // response was due 10:00
    expect(app(SlaMonitor::class)->run()['breached'])->toBe(1)->and(app(SlaMonitor::class)->run()['breached'])->toBe(0);
    expect($ticket->refresh()->response_breached)->toBeTrue()->and($ticket->priority)->toBe('urgent')->and($ticket->escalated_at)->not->toBeNull()
        ->and(EmailDelivery::query()->where('subject', 'like', 'SLA missed%')->value('recipient'))->toBe('tech@provider.example');

    app(Tickets::class)->resolve($ticket, $this->agent, true);
    Date::setTestNow('2026-12-06 10:30:00');
    expect(app(SlaMonitor::class)->run()['closed'])->toBe(1)->and($ticket->refresh()->status)->toBe('closed');
});

it('counts business hours across nights and weekends', function (): void {
    $hours = new BusinessHours('Asia/Kolkata', [1, 2, 3, 4, 5], '09:00', '18:00');
    $friday = CarbonImmutable::parse('2026-11-27 17:00', 'Asia/Kolkata');
    expect($hours->add($friday, 120)->setTimezone('Asia/Kolkata')->format('D H:i'))->toBe('Mon 10:00')
        ->and($hours->add(CarbonImmutable::parse('2026-11-30 07:00', 'Asia/Kolkata'), 30)->setTimezone('Asia/Kolkata')->format('D H:i'))->toBe('Mon 09:30');
});

it('lets only portal users with support rights use the customer API', function (): void {
    $billing = Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_billing'], ['email' => 'b@globex.example']);
    $this->actingAs($billing, 'portal')->getJson("/api/v1/customers/{$this->customer->id}/tickets")->assertOk();
    $this->app['auth']->forgetGuards();
    $this->actingAs($this->agent, 'staff')->getJson("/api/v1/customers/{$this->customer->id}/tickets")->assertUnauthorized();   // staff work in Provider Admin
});

it('serves the knowledge base by visibility, searches it and never returns unsafe HTML', function (): void {
    KbArticle::query()->create(['title' => 'Resetting your server password', 'slug' => 'reset-password', 'body' => '<p>Open the console and run passwd.</p><script>alert(1)</script>', 'visibility' => 'public', 'published' => true]);
    KbArticle::query()->create(['title' => 'Private networking', 'slug' => 'private-networking', 'body' => '<p>Create a VPC tier.</p>', 'visibility' => 'customers', 'published' => true]);
    KbArticle::query()->create(['title' => 'Draft', 'slug' => 'draft', 'body' => '<p>passwd soon</p>', 'visibility' => 'public', 'published' => false]);

    $this->getJson('/api/v1/kb/articles')->assertOk()->assertJsonCount(1, 'data.articles');
    $this->getJson('/api/v1/kb/articles/private-networking')->assertNotFound();
    $this->getJson('/api/v1/kb/articles?q=passwd')->assertJsonCount(1, 'data.articles')->assertJsonPath('data.articles.0.slug', 'reset-password');
    expect($this->getJson('/api/v1/kb/articles/reset-password')->json('data.body'))->not->toContain('<script');

    $this->actingAs($this->member, 'portal')->getJson('/api/v1/kb/articles')->assertJsonCount(2, 'data.articles');
});

it('gives the support team a workspace with internal notes marked, and keeps settings for admins', function (): void {
    $ticket = openTicket([], [pngUpload()]);
    app(Tickets::class)->staffReply($ticket, $this->agent, 'Checked the host logs.', true);

    $this->actingAs($this->agent, 'staff');
    $this->get('/admin/tickets')->assertOk()->assertSee('Server unreachable');
    $this->get("/admin/tickets/{$ticket->id}")->assertOk()->assertSee('INTERNAL NOTE')->assertSee('Checked the host logs.');
    $this->get('/admin/helpdesk/attachments/'.$ticket->attachments()->value('id'))->assertOk();
    $this->get('/admin/sla-report')->assertOk();
    $this->get('/admin/support-sla')->assertForbidden();
});

it('lets admins configure departments, SLA policies and the knowledge base', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'owner'), 'staff');
    foreach (['support-departments', 'support-categories', 'support-sla', 'kb-categories', 'kb-articles'] as $page) {
        $this->get("/admin/{$page}")->assertOk();
    }
});
