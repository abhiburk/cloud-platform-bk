<?php

declare(strict_types=1);

namespace Modules\Operations\Contracts;

/**
 * pending → submitted → in_progress → succeeded | failed; `verifying` when the outcome is unknown (timeout after the
 * provider accepted) — resolved by reading the provider, never by resubmitting (ADR-0008).
 */
enum OperationState: string
{
    case Pending = 'pending';
    case Submitted = 'submitted';
    case InProgress = 'in_progress';
    case Verifying = 'verifying';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function isFinal(): bool
    {
        return in_array($this, [self::Succeeded, self::Failed, self::Cancelled], true);
    }

    /** @return list<string> */
    public static function activeValues(): array
    {
        return [self::Pending->value, self::Submitted->value, self::InProgress->value, self::Verifying->value];
    }
}
