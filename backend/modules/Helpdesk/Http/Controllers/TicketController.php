<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Http\Controllers;

use Illuminate\Foundation\Auth\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Modules\Customers\Contracts\CustomerRef;
use Modules\Helpdesk\Application\Attachments;
use Modules\Helpdesk\Application\Tickets;
use Modules\Helpdesk\Domain\Models\HelpdeskSettings;
use Modules\Helpdesk\Domain\Models\Ticket;
use Modules\Helpdesk\Domain\Models\TicketAttachment;
use Modules\Helpdesk\Domain\Models\TicketCategory;
use Modules\Helpdesk\Domain\Models\TicketEvent;
use Modules\Helpdesk\Domain\Models\TicketMessage;
use Modules\Inventory\Contracts\ResourceDirectory;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Customer tickets (Phase 18). Visible to members with `support.view` on the ticket's customer; `support.create`
 * opens, replies, resolves and reopens. Internal notes, staff-only events and internal attachments are never part of
 * any response here.
 */
final class TicketController
{
    /**
     * Get support options.
     *
     * @response array{data: array{categories: list<array{id: string, name: string}>, priorities: list<string>, max_files: int, max_file_mb: int, file_types: list<string>}}
     */
    public function options(): JsonResponse
    {
        return new JsonResponse(['data' => [
            'categories' => array_values(TicketCategory::query()->where('active', true)->orderBy('sort')->orderBy('name')->get(['id', 'name'])
                ->map(static fn (TicketCategory $c): array => ['id' => $c->id, 'name' => $c->name])->all()),
            'priorities' => Ticket::PRIORITIES, 'max_files' => Attachments::MAX_FILES, 'max_file_mb' => intdiv(Attachments::MAX_BYTES, 1024 * 1024),
            'file_types' => array_values(array_unique(array_merge(...array_values(Attachments::TYPES)))),
        ]]);
    }

    /**
     * List a customer's tickets.
     *
     * `status=open` (default: all not closed) or `status=closed`.
     *
     * @response array{data: list<array{id: string, number: int, subject: string, status: string, priority: string, category: string|null, last_activity_at: string, created_at: string}>}
     */
    public function index(Request $request, string $customer): JsonResponse
    {
        self::authorize($request, $customer, 'support.view');
        $tickets = Ticket::query()->where('customer_id', $customer)
            ->when($request->query('status') === 'closed', static fn ($q) => $q->where('status', 'closed'), static fn ($q) => $q->where('status', '!=', 'closed'))
            ->orderByDesc('last_activity_at')->limit(200)->get();
        $categories = TicketCategory::query()->pluck('name', 'id');

        return new JsonResponse(['data' => array_values($tickets->map(static fn (Ticket $t): array => self::summary($t, $categories->get((string) $t->category_id)))->all())]);
    }

    /**
     * Open a ticket.
     *
     * Multipart: `subject`, `body`, optional `category_id`, `priority` (low, normal, high, urgent), `resource_ids[]`
     * (the customer's own resources), `attachments[]` (≤ 5 files, 10 MB each; images, PDF, text, CSV, log, ZIP).
     */
    public function store(Request $request, string $customer, Tickets $tickets): JsonResponse
    {
        $user = self::authorize($request, $customer, 'support.create');
        $request->validate([
            'subject' => ['required', 'string', 'max:200'], 'body' => ['required', 'string', 'max:20000'],
            'category_id' => ['nullable', 'uuid'], 'priority' => ['nullable', Rule::in(Ticket::PRIORITIES)],
            'resource_ids' => ['nullable', 'array', 'max:20'], 'resource_ids.*' => ['uuid'],
            'attachments' => ['nullable', 'array'], 'attachments.*' => ['file'],
        ]);
        $ticket = $tickets->open($customer, $user, [
            'subject' => $request->string('subject')->toString(), 'body' => $request->string('body')->toString(),
            'category_id' => $request->filled('category_id') ? $request->string('category_id')->toString() : null,
            'priority' => $request->filled('priority') ? $request->string('priority')->toString() : null,
            'resource_ids' => array_values(array_filter((array) $request->input('resource_ids', []), 'is_string')),
        ], self::files($request));

        return new JsonResponse(['data' => self::summary($ticket, null)], 201);
    }

    /**
     * Get a ticket.
     *
     * The conversation as the customer sees it: public messages with their attachments, status history, linked resources.
     *
     * @response array{data: array{id: string, number: int, subject: string, status: string, priority: string, category: string|null, last_activity_at: string, created_at: string, can_reopen: bool, messages: list<array{id: string, author: string, from_support: bool, body: string, created_at: string, attachments: list<array{id: string, filename: string, size: int, mime: string}>}>, history: list<array{kind: string, from: string|null, to: string|null, at: string}>, resources: list<array{id: string, name: string, type: string}>}}
     */
    public function show(Request $request, string $ticket, Tickets $tickets, ResourceDirectory $resources): JsonResponse
    {
        $item = self::ticket($request, $ticket, 'support.view');
        $messages = TicketMessage::query()->where('ticket_id', $item->id)->where('visibility', 'public')->orderBy('created_at')->orderBy('id')->get();
        $files = [];
        foreach (TicketAttachment::query()->whereIn('message_id', $messages->pluck('id'))->orderBy('created_at')->get() as $a) {
            $files[$a->message_id][] = ['id' => $a->id, 'filename' => $a->filename, 'size' => $a->size, 'mime' => $a->mime];
        }
        $window = HelpdeskSettings::current()->reopen_days;

        return new JsonResponse(['data' => self::summary($item, TicketCategory::query()->whereKey($item->category_id)->value('name')) + [
            'can_reopen' => $item->status === 'resolved' || ($item->status === 'closed' && $item->resolved_at?->addDays($window)->isFuture() === true),
            'messages' => array_values($messages->map(static fn (TicketMessage $m): array => [
                'id' => $m->id, 'author' => $m->author_name, 'from_support' => $m->author_type !== 'customer', 'body' => $m->body, 'created_at' => $m->created_at->toIso8601ZuluString(),
                'attachments' => $files[$m->id] ?? [],
            ])->all()),
            'history' => array_values(TicketEvent::query()->where('ticket_id', $item->id)->where('internal', false)->whereIn('kind', ['opened', 'status', 'priority'])
                ->orderBy('created_at')->get()->map(static fn (TicketEvent $e): array => ['kind' => $e->kind, 'from' => $e->from_value, 'to' => $e->to_value, 'at' => $e->created_at->toIso8601ZuluString()])->all()),
            'resources' => array_values(array_filter(array_map(static function (string $id) use ($resources): ?array {
                $r = $resources->find($id);

                return $r === null ? null : ['id' => $r->id, 'name' => $r->name, 'type' => $r->type->value];
            }, $tickets->resourceIds($item)))),
        ]]);
    }

    /** Reply to a ticket (multipart: `body`, `attachments[]`). */
    public function reply(Request $request, string $ticket, Tickets $tickets): JsonResponse
    {
        $item = self::ticket($request, $ticket, 'support.create');
        $request->validate(['body' => ['required', 'string', 'max:20000'], 'attachments' => ['nullable', 'array'], 'attachments.*' => ['file']]);
        $message = $tickets->customerReply($item, self::user($request), $request->string('body')->toString(), self::files($request));

        return new JsonResponse(['data' => ['id' => $message->id, 'status' => $item->refresh()->status]], 201);
    }

    /** Mark a ticket resolved. */
    public function resolve(Request $request, string $ticket, Tickets $tickets): JsonResponse
    {
        $item = self::ticket($request, $ticket, 'support.create');
        $tickets->resolve($item, self::user($request), false);

        return new JsonResponse(['data' => ['status' => $item->refresh()->status]]);
    }

    /** Reopen a resolved ticket, or a closed one within the provider's reopen window. */
    public function reopen(Request $request, string $ticket, Tickets $tickets): JsonResponse
    {
        $item = self::ticket($request, $ticket, 'support.create');
        $tickets->reopen($item, self::user($request));

        return new JsonResponse(['data' => ['status' => $item->refresh()->status]]);
    }

    /** Download an attachment (only from the ticket's public messages). */
    public function attachment(Request $request, string $ticket, string $attachment): StreamedResponse
    {
        $item = self::ticket($request, $ticket, 'support.view');
        $file = TicketAttachment::query()->where('ticket_id', $item->id)->whereKey($attachment)
            ->whereIn('message_id', TicketMessage::query()->where('ticket_id', $item->id)->where('visibility', 'public')->select('id'))->first();
        abort_if($file === null || ! Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->download($file->path, $file->filename, [
            'Content-Type' => $file->mime, 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox", 'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return array{id: string, number: int, subject: string, status: string, priority: string, category: string|null, last_activity_at: string, created_at: string} */
    private static function summary(Ticket $t, mixed $category): array
    {
        return ['id' => $t->id, 'number' => $t->number, 'subject' => $t->subject, 'status' => $t->status, 'priority' => $t->priority,
            'category' => is_string($category) ? $category : null, 'last_activity_at' => $t->last_activity_at->toIso8601ZuluString(), 'created_at' => $t->created_at->toIso8601ZuluString()];
    }

    private static function ticket(Request $request, string $id, string $permission): Ticket
    {
        $ticket = Ticket::query()->find($id) ?? abort(404);
        self::authorize($request, $ticket->customer_id, $permission);

        return $ticket;
    }

    private static function authorize(Request $request, string $customer, string $permission): User
    {
        $user = self::user($request);
        $ref = new CustomerRef($customer);
        abort_unless($user->can('support.view', $ref), 404);
        abort_unless($user->can($permission, $ref), 403);

        return $user;
    }

    /** Customers only: staff work in Provider Admin. */
    private static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->getTable() === 'portal_users', 403);

        return $user;
    }

    /** @return list<UploadedFile> */
    private static function files(Request $request): array
    {
        $files = $request->file('attachments', []);

        return array_values(array_filter(is_array($files) ? $files : [$files], static fn (mixed $f): bool => $f instanceof UploadedFile));
    }
}
