<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Application;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Helpdesk\Domain\Models\HelpdeskSettings;
use Modules\Helpdesk\Domain\Models\SlaPolicy;
use Modules\Helpdesk\Domain\Models\Ticket;
use Modules\Identity\Contracts\StaffDirectory;
use Modules\Shared\Contracts\TemplatedMail;

/**
 * Every few minutes: marks missed response and resolution targets, escalates (priority one step up when the policy
 * says so, staff alerted), and closes tickets resolved longer ago than the tenant's auto-close window.
 */
final readonly class SlaMonitor
{
    private const NEXT = ['low' => 'normal', 'normal' => 'high', 'high' => 'urgent', 'urgent' => 'urgent'];

    public function __construct(private Tickets $tickets, private TemplatedMail $mail, private StaffDirectory $staff) {}

    /** @return array{breached: int, closed: int} */
    public function run(): array
    {
        $now = Date::now();
        $breached = 0;
        $open = static fn (Builder $q) => $q->whereNotIn('status', ['resolved', 'closed']);

        foreach (Ticket::query()->where($open)->where('response_breached', false)->whereNull('first_responded_at')->where('first_response_due_at', '<', $now)->get() as $ticket) {
            if (Ticket::query()->whereKey($ticket->id)->where('response_breached', false)->update(['response_breached' => true]) === 1) {
                $this->breach($ticket->refresh(), 'first response');
                $breached++;
            }
        }
        foreach (Ticket::query()->where($open)->where('resolution_breached', false)->where('resolution_due_at', '<', $now)->get() as $ticket) {
            if (Ticket::query()->whereKey($ticket->id)->where('resolution_breached', false)->update(['resolution_breached' => true]) === 1) {
                $this->breach($ticket->refresh(), 'resolution');
                $breached++;
            }
        }

        $closed = 0;
        $before = $now->copy()->subDays(HelpdeskSettings::current()->auto_close_days);
        foreach (Ticket::query()->where('status', 'resolved')->where('resolved_at', '<', $before)->get() as $ticket) {
            DB::transaction(function () use ($ticket): void {
                $this->tickets->event($ticket, 'status', 'resolved', 'closed', 'system');
                $ticket->forceFill(['status' => 'closed', 'closed_at' => Date::now()])->save();
            });
            $closed++;
        }

        return ['breached' => $breached, 'closed' => $closed];
    }

    private function breach(Ticket $ticket, string $target): void
    {
        $this->tickets->event($ticket, 'sla_breach', null, $target, 'system', true);
        $policy = $ticket->sla_policy_id === null ? null : SlaPolicy::query()->find($ticket->sla_policy_id);
        if ($policy?->escalate_priority === true && $ticket->priority !== 'urgent') {
            $this->tickets->event($ticket, 'priority', $ticket->priority, self::NEXT[$ticket->priority], 'system (escalation)');
            $ticket->priority = self::NEXT[$ticket->priority];
        }
        $ticket->escalated_at = Date::now()->toImmutable();
        $ticket->save();
        $this->tickets->event($ticket, 'escalated', null, $ticket->priority, 'system', true);

        $email = $ticket->department_id === null ? null : DB::table('helpdesk_departments')->where('id', $ticket->department_id)->value('email');
        foreach (array_unique(array_filter([is_string($email) ? $email : null, $ticket->assigned_to === null ? null : $this->staff->find($ticket->assigned_to)?->email])) as $to) {
            $this->mail->relay('helpdesk', $to, "SLA missed ({$target}): #{$ticket->number} {$ticket->subject}",
                "The {$target} target for ticket #{$ticket->number} was missed. Priority is now {$ticket->priority}.", $ticket->customer_id);
        }
    }
}
