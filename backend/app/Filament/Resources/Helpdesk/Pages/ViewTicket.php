<?php

declare(strict_types=1);

namespace App\Filament\Resources\Helpdesk\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Helpdesk\TicketResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Modules\Customers\Domain\Models\Customer;
use Modules\Helpdesk\Application\Tickets;
use Modules\Helpdesk\Domain\Models\Department;
use Modules\Helpdesk\Domain\Models\Ticket;
use Modules\Helpdesk\Domain\Models\TicketAttachment;
use Modules\Helpdesk\Domain\Models\TicketEvent;
use Modules\Helpdesk\Domain\Models\TicketMessage;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Inventory\Domain\Models\Resource as InfraResource;
use Modules\Shared\Domain\Scalar;

/** One ticket: customer, conversation (internal notes marked, never shown to the customer), history, actions. */
final class ViewTicket extends ViewRecord
{
    protected static string $resource = TicketResource::class;

    public function getTitle(): string
    {
        return "#{$this->ticket()->number} {$this->ticket()->subject}";
    }

    public function infolist(Schema $schema): Schema
    {
        $t = $this->ticket();
        $customer = Customer::query()->find($t->customer_id);

        return $schema->components([
            Grid::make(3)->schema([
                Section::make('Ticket')->columnSpan(1)->schema([
                    TextEntry::make('status')->badge(), TextEntry::make('priority')->badge(),
                    TextEntry::make('department')->state(Scalar::string(Department::query()->whereKey($t->department_id)->value('name') ?? '—')),
                    TextEntry::make('assignee')->state(Scalar::string(StaffUser::query()->whereKey($t->assigned_to)->value('name') ?? 'Unassigned')),
                    TextEntry::make('first_response_due_at')->label('First response due')->dateTime()->placeholder('No SLA')
                        ->color($t->response_breached ? 'danger' : null)->helperText($t->first_responded_at ? 'Answered '.$t->first_responded_at->diffForHumans() : null),
                    TextEntry::make('resolution_due_at')->label('Resolution due')->dateTime()->placeholder('No SLA')->color($t->resolution_breached ? 'danger' : null),
                    TextEntry::make('escalated_at')->dateTime()->placeholder('—'),
                ]),
                Section::make('Customer')->columnSpan(1)->schema([
                    TextEntry::make('customer_name')->label('Customer')->state($customer->name ?? '—')
                        ->url($customer === null ? null : CustomerResource::getUrl('view', ['record' => $customer])),
                    TextEntry::make('customer_email')->label('Email')->state($customer->email ?? '—'),
                    TextEntry::make('customer_status')->label('Status')->state($customer->status ?? '—')->badge(),
                    TextEntry::make('resources')->label('Linked resources')->listWithLineBreaks()
                        ->state(fn (): array => array_map(static fn (string $id): string => Scalar::string(InfraResource::query()->whereKey($id)->value('name') ?? $id), app(Tickets::class)->resourceIds($t)) ?: ['None']),
                ]),
                Section::make('History')->columnSpan(1)->schema([
                    TextEntry::make('history')->hiddenLabel()->listWithLineBreaks()->state(TicketEvent::query()->where('ticket_id', $t->id)->orderBy('created_at')->get()
                        ->map(static fn (TicketEvent $e): string => $e->created_at->format('Y-m-d H:i').' · '.$e->kind.($e->to_value !== null ? ': '.($e->from_value !== null ? "{$e->from_value} → " : '').$e->to_value : '').' · '.$e->actor)->all()),
                ]),
            ]),
            Section::make('Conversation')->schema([TextEntry::make('conversation')->hiddenLabel()->state(fn (): HtmlString => $this->conversation())]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        $manage = static fn (): bool => auth('staff')->user()?->can('support.manage') === true;
        $files = static fn (): FileUpload => FileUpload::make('attachments')->multiple()->maxFiles(5)->maxSize(10240)->disk('local')->directory('helpdesk-uploads')
            ->visibility('private')->storeFileNamesIn('attachment_names');

        return [
            Action::make('reply')->label('Reply')->icon('heroicon-o-chat-bubble-left-right')->visible($manage)
                ->schema([Textarea::make('body')->label('Reply to the customer')->required()->rows(6)->maxLength(20000), $files()])
                ->action(fn (array $data) => $this->post(Scalar::map($data), false)),
            Action::make('note')->label('Internal note')->color('gray')->icon('heroicon-o-lock-closed')->visible($manage)
                ->modalDescription('Only staff see internal notes. Customers never do.')
                ->schema([Textarea::make('body')->label('Note')->required()->rows(5)->maxLength(20000), $files()])
                ->action(fn (array $data) => $this->post(Scalar::map($data), true)),
            ActionGroup::make([
                Action::make('update')->label('Assign / change')->icon('heroicon-o-adjustments-horizontal')
                    ->fillForm(fn (): array => ['department_id' => $this->ticket()->department_id, 'assigned_to' => $this->ticket()->assigned_to, 'priority' => $this->ticket()->priority, 'status' => $this->ticket()->status])
                    ->schema([
                        Select::make('department_id')->label('Department')->options(static fn (): array => Department::query()->where('active', true)->orderBy('name')->pluck('name', 'id')->all()),
                        Select::make('assigned_to')->label('Agent')->searchable()->options(static fn (): array => StaffUser::query()->where('status', 'active')->orderBy('name')->get()
                            ->filter(static fn (StaffUser $u): bool => $u->can('support.manage'))->pluck('name', 'id')->all()),
                        Select::make('priority')->options(array_combine(Ticket::PRIORITIES, array_map('ucfirst', Ticket::PRIORITIES)))->required(),
                        Select::make('status')->required()->options(['open' => 'Open', 'awaiting_staff' => 'Awaiting staff', 'awaiting_customer' => 'Awaiting customer', 'resolved' => 'Resolved', 'closed' => 'Closed']),
                    ])
                    ->action(function (array $data): void {
                        app(Tickets::class)->update($this->ticket(), $this->staff(), Scalar::nullableString($data['department_id'] ?? null) ?: null,
                            Scalar::nullableString($data['assigned_to'] ?? null) ?: null, Scalar::string($data['priority'] ?? 'normal'), Scalar::string($data['status'] ?? 'open'));
                        $this->done('Ticket updated');
                    }),
                Action::make('resources')->label('Linked resources')->icon('heroicon-o-server-stack')
                    ->fillForm(fn (): array => ['resource_ids' => app(Tickets::class)->resourceIds($this->ticket())])
                    ->schema([Select::make('resource_ids')->label('Resources of this customer')->multiple()->searchable()
                        ->options(fn (): array => InfraResource::query()->where('customer_id', $this->ticket()->customer_id)->orderBy('name')->pluck('name', 'id')->all())])
                    ->action(function (array $data): void {
                        app(Tickets::class)->linkResources($this->ticket(), Scalar::strings(is_array($data['resource_ids'] ?? null) ? $data['resource_ids'] : []), $this->staff());
                        $this->done('Resources linked');
                    }),
                Action::make('resolve')->label('Resolve')->icon('heroicon-o-check-circle')->color('success')->requiresConfirmation()
                    ->visible(fn (): bool => $this->ticket()->isOpen())
                    ->action(function (): void {
                        app(Tickets::class)->resolve($this->ticket(), $this->staff(), true);
                        $this->done('Resolved; the customer was notified');
                    }),
            ])->label('More')->button()->color('gray')->visible($manage),
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function post(array $data, bool $internal): void
    {
        $paths = Scalar::strings(is_array($data['attachments'] ?? null) ? $data['attachments'] : []);
        $names = Scalar::map($data['attachment_names'] ?? null);
        $uploads = array_map(static fn (string $p): UploadedFile => new UploadedFile(Storage::disk('local')->path($p), Scalar::string($names[$p] ?? basename($p)), null, null, true), $paths);
        try {
            app(Tickets::class)->staffReply($this->ticket(), $this->staff(), Scalar::string($data['body'] ?? ''), $internal, $uploads);
        } catch (ValidationException $exception) {
            Notification::make()->title('Not sent')->body($exception->getMessage())->danger()->send();

            return;
        } finally {
            Storage::disk('local')->delete($paths);
        }
        $this->done($internal ? 'Internal note added' : 'Reply sent to the customer');
    }

    private function conversation(): HtmlString
    {
        $t = $this->ticket();
        $files = TicketAttachment::query()->where('ticket_id', $t->id)->get()->groupBy('message_id');
        $html = '';
        foreach (TicketMessage::query()->where('ticket_id', $t->id)->orderBy('created_at')->orderBy('id')->get() as $m) {
            $internal = $m->visibility === 'internal';
            $style = $internal ? 'background:#fef9c3;border-color:#facc15' : ($m->author_type === 'customer' ? 'background:transparent' : 'background:rgba(127,127,127,.06)');
            $links = '';
            foreach ($files->get($m->id) ?? [] as $a) {
                /** @var TicketAttachment $a */
                $links .= '<a href="'.e(route('helpdesk.staff-attachment', ['attachment' => $a->id])).'" style="margin-right:12px;text-decoration:underline">'.e($a->filename).' ('.e((string) max(1, intdiv($a->size, 1024))).' KB)</a>';
            }
            $html .= '<div style="border:1px solid rgba(127,127,127,.25);border-radius:8px;padding:12px 14px;margin-bottom:10px;'.$style.'">'
                .'<div style="font-size:12px;opacity:.75;margin-bottom:6px"><strong>'.e($m->author_name).'</strong> · '.e($m->author_type).($internal ? ' · <strong>INTERNAL NOTE</strong>' : '').' · '.e($m->created_at->format('Y-m-d H:i')).'</div>'
                .'<div style="white-space:pre-wrap">'.e($m->body).'</div>'.($links !== '' ? '<div style="margin-top:8px;font-size:13px">'.$links.'</div>' : '').'</div>';
        }

        return new HtmlString($html);
    }

    private function done(string $message): void
    {
        Notification::make()->title($message)->success()->send();
        $this->redirect(TicketResource::getUrl('view', ['record' => $this->ticket()]));
    }

    private function ticket(): Ticket
    {
        $record = $this->getRecord();

        return $record instanceof Ticket ? $record : abort(404);
    }

    private function staff(): StaffUser
    {
        $user = auth('staff')->user();

        return $user instanceof StaffUser ? $user : abort(403);
    }
}
