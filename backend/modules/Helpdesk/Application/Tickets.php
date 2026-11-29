<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Application;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Helpdesk\Domain\BusinessHours;
use Modules\Helpdesk\Domain\Models\HelpdeskSettings;
use Modules\Helpdesk\Domain\Models\SlaPolicy;
use Modules\Helpdesk\Domain\Models\Ticket;
use Modules\Helpdesk\Domain\Models\TicketCategory;
use Modules\Helpdesk\Domain\Models\TicketEvent;
use Modules\Helpdesk\Domain\Models\TicketMessage;
use Modules\Identity\Contracts\StaffDirectory;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Shared\Contracts\CustomerEvents;
use Modules\Shared\Contracts\CustomerNotifier;
use Modules\Shared\Contracts\TemplatedMail;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;

/**
 * Tickets (Phase 18, ADR-0036). Status: open → awaiting_staff ↔ awaiting_customer → resolved → closed; customers may
 * reopen within the tenant's window. Every change is a ticket event; internal notes and staff-only events never reach
 * customers. Customers hear by portal and email (templates ticket.*), staff by email to the department and assignee.
 */
final readonly class Tickets
{
    public function __construct(
        private ResourceDirectory $resources,
        private CustomerNotifier $notifier,
        private TemplatedMail $mail,
        private StaffDirectory $staff,
        private TenantContext $tenant,
        private Audit $audit,
    ) {}

    /**
     * @param  array{subject: string, body: string, category_id?: string|null, priority?: string|null, resource_ids?: list<string>}  $data
     * @param  list<UploadedFile>  $files
     */
    public function open(string $customerId, Model $by, array $data, array $files = []): Ticket
    {
        Attachments::validate($files);
        $category = isset($data['category_id']) ? TicketCategory::query()->whereKey($data['category_id'])->where('active', true)->first() : null;
        if (isset($data['category_id']) && $category === null) {
            throw ValidationException::withMessages(['category_id' => 'Choose one of the listed categories.']);
        }
        $priority = in_array($data['priority'] ?? null, Ticket::PRIORITIES, true) ? (string) $data['priority'] : 'normal';
        $resourceIds = $this->ownResources($customerId, $data['resource_ids'] ?? []);

        $ticket = DB::transaction(function () use ($customerId, $by, $data, $files, $category, $priority, $resourceIds): Ticket {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['tickets:'.$this->tenant->tenantId()]);
            $now = Date::now()->toImmutable();
            $ticket = Ticket::query()->create([
                'number' => Scalar::int(Ticket::query()->max('number')) + 1,
                'customer_id' => $customerId, 'opened_by' => Scalar::string($by->getKey()), 'subject' => Str::limit(trim($data['subject']), 195),
                'category_id' => $category?->id, 'department_id' => $category?->department_id, 'priority' => $priority, 'status' => 'open', 'last_activity_at' => $now,
            ]);
            $this->applySla($ticket, $now);
            $message = $this->message($ticket, 'customer', $by, 'public', $data['body']);
            Attachments::store($message, $files);
            foreach ($resourceIds as $id) {
                DB::table('ticket_resources')->insert(['tenant_id' => $this->tenant->tenantId(), 'ticket_id' => $ticket->id, 'resource_id' => $id]);
            }
            $this->event($ticket, 'opened', null, 'open', self::name($by));
            $this->audit->record('ticket.opened', $ticket, ['number' => $ticket->number, 'priority' => $priority], null);

            return $ticket;
        });

        $this->notifyCustomer($ticket, 'ticket.created', "Ticket #{$ticket->number} received", 'We will reply as soon as possible.');
        $this->alertStaff($ticket, "New ticket #{$ticket->number}: {$ticket->subject}", $data['body']);

        return $ticket;
    }

    /** @param  list<UploadedFile>  $files */
    public function customerReply(Ticket $ticket, Model $by, string $body, array $files = []): TicketMessage
    {
        if ($ticket->status === 'closed') {
            throw ValidationException::withMessages(['body' => 'This ticket is closed. Reopen it or open a new ticket.']);
        }
        Attachments::validate($files);
        $message = DB::transaction(function () use ($ticket, $by, $body, $files): TicketMessage {
            $message = $this->message($ticket, 'customer', $by, 'public', $body);
            Attachments::store($message, $files);
            $this->moveTo($ticket, $ticket->status === 'resolved' ? 'awaiting_staff' : ($ticket->status === 'open' ? 'open' : 'awaiting_staff'), self::name($by));
            $ticket->forceFill(['last_activity_at' => Date::now(), 'resolved_at' => null])->save();

            return $message;
        });
        $this->alertStaff($ticket, "Reply on #{$ticket->number}: {$ticket->subject}", $body);

        return $message;
    }

    /**
     * A staff reply (public: the customer sees it and the ticket waits for them) or an internal note (never shown).
     *
     * @param  list<UploadedFile>  $files
     */
    public function staffReply(Ticket $ticket, Model $by, string $body, bool $internal, array $files = []): TicketMessage
    {
        Attachments::validate($files);
        $message = DB::transaction(function () use ($ticket, $by, $body, $internal, $files): TicketMessage {
            $message = $this->message($ticket, 'staff', $by, $internal ? 'internal' : 'public', $body);
            Attachments::store($message, $files);
            if (! $internal) {
                if ($ticket->first_responded_at === null) {
                    $ticket->first_responded_at = Date::now()->toImmutable();
                }
                $ticket->last_activity_at = Date::now()->toImmutable();
                $ticket->save();
                if ($ticket->isOpen()) {
                    $this->moveTo($ticket, 'awaiting_customer', self::name($by));
                }
            }

            return $message;
        });
        if (! $internal) {
            $this->notifyCustomer($ticket, 'ticket.replied', "New reply on ticket #{$ticket->number}", Str::limit($body, 300), ['message' => Str::limit($body, 2000)]);
        }

        return $message;
    }

    public function resolve(Ticket $ticket, Model $by, bool $byStaff): void
    {
        if (! $ticket->isOpen()) {
            return;
        }
        DB::transaction(function () use ($ticket, $by): void {
            $ticket->forceFill(['resolved_at' => Date::now(), 'last_activity_at' => Date::now()])->save();
            $this->moveTo($ticket, 'resolved', self::name($by));
        });
        if ($byStaff) {
            $this->notifyCustomer($ticket, 'ticket.resolved', "Ticket #{$ticket->number} resolved", 'Reply or reopen it if anything is still open.');
        }
    }

    /** Customers reopen resolved tickets, and closed ones within the tenant's reopen window. */
    public function reopen(Ticket $ticket, Model $by): void
    {
        $window = HelpdeskSettings::current()->reopen_days;
        $allowed = $ticket->status === 'resolved'
            || ($ticket->status === 'closed' && $ticket->resolved_at !== null && $ticket->resolved_at->addDays($window)->isFuture());
        if (! $allowed) {
            throw ValidationException::withMessages(['ticket' => "Only resolved tickets, or tickets closed in the last {$window} days, can be reopened. Please open a new ticket."]);
        }
        DB::transaction(function () use ($ticket, $by): void {
            $ticket->forceFill(['resolved_at' => null, 'closed_at' => null, 'last_activity_at' => Date::now()])->save();
            $this->moveTo($ticket, 'awaiting_staff', self::name($by));
        });
        $this->alertStaff($ticket, "Reopened #{$ticket->number}: {$ticket->subject}", 'The customer reopened this ticket.');
    }

    /** Staff changes: department, assignee, priority, status. Recalculates the SLA when department or priority change. */
    public function update(Ticket $ticket, Model $by, ?string $departmentId, ?string $assignee, string $priority, string $status): void
    {
        if (! in_array($priority, Ticket::PRIORITIES, true) || ! in_array($status, ['open', 'awaiting_staff', 'awaiting_customer', 'resolved', 'closed'], true)) {
            throw ValidationException::withMessages(['priority' => 'Unknown priority or status.']);
        }
        if ($assignee !== null && $this->staff->find($assignee) === null) {
            throw ValidationException::withMessages(['assigned_to' => 'Choose an active staff member.']);
        }
        $actor = self::name($by);
        $notifyResolved = false;
        DB::transaction(function () use ($ticket, $departmentId, $assignee, $priority, $status, $actor, &$notifyResolved): void {
            $slaChanged = false;
            if ($ticket->department_id !== $departmentId) {
                $this->event($ticket, 'department', $ticket->department_id, $departmentId, $actor, true);
                $ticket->department_id = $departmentId;
                $slaChanged = true;
            }
            if ($ticket->assigned_to !== $assignee) {
                $this->event($ticket, 'assigned', $this->staffName($ticket->assigned_to), $this->staffName($assignee), $actor, true);
                $ticket->assigned_to = $assignee;
            }
            if ($ticket->priority !== $priority) {
                $this->event($ticket, 'priority', $ticket->priority, $priority, $actor);
                $ticket->priority = $priority;
                $slaChanged = true;
            }
            $ticket->save();
            if ($slaChanged) {
                $this->applySla($ticket, $ticket->created_at->toImmutable());
            }
            if ($ticket->status !== $status) {
                $notifyResolved = $status === 'resolved';
                $ticket->forceFill([
                    'resolved_at' => $status === 'resolved' ? Date::now() : ($status === 'closed' ? ($ticket->resolved_at ?? Date::now()) : null),
                    'closed_at' => $status === 'closed' ? Date::now() : null,
                ])->save();
                $this->moveTo($ticket, $status, $actor);
            }
        });
        if ($assignee !== null) {
            $this->alertAssignee($ticket);
        }
        if ($notifyResolved) {
            $this->notifyCustomer($ticket, 'ticket.resolved', "Ticket #{$ticket->number} resolved", 'Reply or reopen it if anything is still open.');
        }
    }

    /** @param  list<string>  $resourceIds */
    public function linkResources(Ticket $ticket, array $resourceIds, Model $by): void
    {
        $ids = $this->ownResources($ticket->customer_id, $resourceIds);
        DB::transaction(function () use ($ticket, $ids, $by): void {
            DB::table('ticket_resources')->where('ticket_id', $ticket->id)->delete();
            foreach ($ids as $id) {
                DB::table('ticket_resources')->insert(['tenant_id' => $this->tenant->tenantId(), 'ticket_id' => $ticket->id, 'resource_id' => $id]);
            }
            $this->event($ticket, 'resources', null, (string) count($ids), self::name($by), true);
        });
    }

    /** @return list<string> */
    public function resourceIds(Ticket $ticket): array
    {
        return Scalar::strings(DB::table('ticket_resources')->where('ticket_id', $ticket->id)->pluck('resource_id'));
    }

    public function event(Ticket $ticket, string $kind, ?string $from, ?string $to, string $actor, bool $internal = false): void
    {
        TicketEvent::query()->create(['ticket_id' => $ticket->id, 'kind' => $kind, 'from_value' => $from === null ? null : Str::limit($from, 115),
            'to_value' => $to === null ? null : Str::limit($to, 115), 'actor' => Str::limit($actor, 155), 'internal' => $internal, 'created_at' => Date::now()]);
    }

    /** Target times from the matching policy (department + priority, else any department + priority). */
    private function applySla(Ticket $ticket, CarbonImmutable $from): void
    {
        $policy = SlaPolicy::query()->where('priority', $ticket->priority)->where('department_id', $ticket->department_id)->first()
            ?? SlaPolicy::query()->where('priority', $ticket->priority)->whereNull('department_id')->first();
        if ($policy === null) {
            $ticket->forceFill(['sla_policy_id' => null, 'first_response_due_at' => null, 'resolution_due_at' => null])->save();

            return;
        }
        $settings = HelpdeskSettings::current();
        $hours = new BusinessHours($settings->timezone, array_map('intval', $settings->business_days), substr($settings->business_start, 0, 5), substr($settings->business_end, 0, 5));
        $due = static fn (int $minutes): CarbonImmutable => $policy->business_hours ? $hours->add($from, $minutes) : $from->addMinutes($minutes);
        $ticket->forceFill(['sla_policy_id' => $policy->id, 'first_response_due_at' => $due($policy->first_response_minutes), 'resolution_due_at' => $due($policy->resolution_minutes)])->save();
    }

    private function moveTo(Ticket $ticket, string $status, string $actor): void
    {
        if ($ticket->status === $status) {
            return;
        }
        $this->event($ticket, 'status', $ticket->status, $status, $actor);
        $ticket->forceFill(['status' => $status])->save();
    }

    private function message(Ticket $ticket, string $type, Model $by, string $visibility, string $body): TicketMessage
    {
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > 20000) {
            throw ValidationException::withMessages(['body' => 'Write a message (up to 20,000 characters).']);
        }

        return TicketMessage::query()->create(['ticket_id' => $ticket->id, 'author_type' => $type, 'author_id' => Scalar::string($by->getKey()),
            'author_name' => Str::limit(self::name($by), 115), 'visibility' => $visibility, 'body' => $body, 'created_at' => Date::now()]);
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function ownResources(string $customerId, array $ids): array
    {
        $own = [];
        foreach (array_unique($ids) as $id) {
            $resource = Str::isUuid($id) ? $this->resources->find($id) : null;
            if ($resource === null || $resource->customerId !== $customerId) {
                throw ValidationException::withMessages(['resource_ids' => 'You can only link your own resources.']);
            }
            $own[] = $resource->id;
        }

        return array_slice($own, 0, 20);
    }

    /** @param  array<string, string>  $extra */
    private function notifyCustomer(Ticket $ticket, string $kind, string $title, string $body, array $extra = []): void
    {
        $this->notifier->notify($ticket->customer_id, $kind, $title, $body, "/support/tickets/{$ticket->id}", 'support.view', $kind,
            ['ticket_number' => (string) $ticket->number, 'ticket_subject' => $ticket->subject] + $extra);
        app(CustomerEvents::class)->publish($ticket->customer_id, $kind, ['ticket_id' => $ticket->id, 'number' => $ticket->number, 'subject' => $ticket->subject,
            'status' => $ticket->status, 'priority' => $ticket->priority]);
    }

    private function alertStaff(Ticket $ticket, string $subject, string $text): void
    {
        $email = $ticket->department_id === null ? null : DB::table('helpdesk_departments')->where('id', $ticket->department_id)->where('active', true)->value('email');
        foreach (array_unique(array_filter([is_string($email) ? $email : null, $ticket->assigned_to === null ? null : $this->staff->find($ticket->assigned_to)?->email])) as $to) {
            $this->mail->relay('helpdesk', $to, $subject, Str::limit($text, 4000)."\n\nOpen the ticket in Provider Admin → Support → Tickets (#{$ticket->number}).", $ticket->customer_id);
        }
    }

    private function alertAssignee(Ticket $ticket): void
    {
        $member = $ticket->assigned_to === null ? null : $this->staff->find($ticket->assigned_to);
        if ($member !== null) {
            $this->mail->relay('helpdesk', $member->email, "Assigned to you: #{$ticket->number} {$ticket->subject}", "Ticket #{$ticket->number} ({$ticket->priority}) is now assigned to you.", $ticket->customer_id);
        }
    }

    private function staffName(?string $id): ?string
    {
        return $id === null ? null : ($this->staff->find($id)->name ?? $id);
    }

    private static function name(Model $user): string
    {
        return Scalar::string($user->getAttribute('name')) ?: 'Unknown';
    }
}
