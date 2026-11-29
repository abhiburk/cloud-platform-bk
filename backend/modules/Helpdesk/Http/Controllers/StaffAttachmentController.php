<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Modules\Helpdesk\Domain\Models\TicketAttachment;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class StaffAttachmentController
{
    public function __invoke(Request $request, string $attachment): StreamedResponse
    {
        abort_unless($request->user('staff')?->can('support.view') === true, 403);
        $file = TicketAttachment::query()->find($attachment);
        abort_if($file === null || ! Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->download($file->path, $file->filename, [
            'Content-Type' => $file->mime, 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox", 'Cache-Control' => 'private, no-store',
        ]);
    }
}
