<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

enum OperationState: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function isFinal(): bool
    {
        return $this === self::Succeeded || $this === self::Failed;
    }
}
