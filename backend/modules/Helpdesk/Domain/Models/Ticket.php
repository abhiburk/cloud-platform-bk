<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Domain\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Shared\Domain\TenantModel;

/**
 * @property string $id
 * @property int $number
 * @property string $customer_id
 * @property string $opened_by
 * @property string $subject
 * @property string|null $category_id
 * @property string|null $department_id
 * @property string $priority low|normal|high|urgent
 * @property string $status open|awaiting_staff|awaiting_customer|resolved|closed
 * @property string|null $assigned_to
 * @property string|null $sla_policy_id
 * @property CarbonImmutable|null $first_response_due_at
 * @property CarbonImmutable|null $resolution_due_at
 * @property CarbonImmutable|null $first_responded_at
 * @property bool $response_breached
 * @property bool $resolution_breached
 * @property CarbonImmutable|null $escalated_at
 * @property CarbonImmutable|null $resolved_at
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable $last_activity_at
 * @property CarbonImmutable $created_at
 */
final class Ticket extends TenantModel
{
    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['number' => 'integer', 'response_breached' => 'boolean', 'resolution_breached' => 'boolean', 'first_response_due_at' => 'immutable_datetime',
            'resolution_due_at' => 'immutable_datetime', 'first_responded_at' => 'immutable_datetime', 'escalated_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime', 'last_activity_at' => 'immutable_datetime'];
    }

    /** @return HasMany<TicketMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return HasMany<TicketAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class);
    }

    /** @return HasMany<TicketEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(TicketEvent::class)->orderBy('created_at')->orderBy('id');
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, ['resolved', 'closed'], true);
    }
}
