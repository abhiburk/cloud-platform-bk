<?php

declare(strict_types=1);

namespace Modules\Orchestration\Contracts;

/**
 * received → (awaiting_preauthorization) → provisioning → completed | failed;
 * rejected = billing said no before anything was created; cancelled = withdrawn before provisioning.
 */
enum OrderStatus: string
{
    case Received = 'received';
    case AwaitingPreauthorization = 'awaiting_preauthorization';
    case Provisioning = 'provisioning';
    case Completed = 'completed';
    case Failed = 'failed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function isFinal(): bool
    {
        return in_array($this, [self::Completed, self::Failed, self::Rejected, self::Cancelled], true);
    }

    /** @return list<string> */
    public static function activeValues(): array
    {
        return [self::Received->value, self::AwaitingPreauthorization->value, self::Provisioning->value];
    }
}
