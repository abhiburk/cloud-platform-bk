<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Contracts;

/** Optional virus scanning of uploads (Q-23); configure `cloud-platform.helpdesk.scanner` with an implementation. */
interface AttachmentScanner
{
    /** @return string|null why the file is refused, or null when it is clean */
    public function scan(string $absolutePath): ?string;
}
