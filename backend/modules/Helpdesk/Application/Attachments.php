<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Application;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Helpdesk\Contracts\AttachmentScanner;
use Modules\Helpdesk\Domain\Models\TicketAttachment;
use Modules\Helpdesk\Domain\Models\TicketMessage;

/**
 * Ticket attachments: type decided from the file's content (never its name or the browser's claim) against an
 * allow-list, size and count limits, optional virus scan, private storage, sanitised display name.
 */
final class Attachments
{
    public const MAX_FILES = 5;

    public const MAX_BYTES = 10 * 1024 * 1024;

    /** Content type → allowed extensions. No HTML, SVG, scripts or executables. */
    public const TYPES = [
        'image/png' => ['png'], 'image/jpeg' => ['jpg', 'jpeg'], 'image/gif' => ['gif'], 'image/webp' => ['webp'],
        'application/pdf' => ['pdf'], 'text/plain' => ['txt', 'log', 'csv'], 'text/csv' => ['csv'], 'application/zip' => ['zip'],
    ];

    /**
     * Checks every file before anything is stored, so a bad file never leaves half a message.
     *
     * @param  list<UploadedFile>  $files
     */
    public static function validate(array $files): void
    {
        if (count($files) > self::MAX_FILES) {
            throw ValidationException::withMessages(['attachments' => 'Attach at most '.self::MAX_FILES.' files.']);
        }
        foreach ($files as $i => $file) {
            if (! $file->isValid() || $file->getSize() === false || $file->getSize() > self::MAX_BYTES || $file->getSize() === 0) {
                throw ValidationException::withMessages(["attachments.{$i}" => 'Each file must be between 1 byte and 10 MB.']);
            }
            $mime = self::detect($file);
            $extension = Str::lower($file->getClientOriginalExtension());
            if (! isset(self::TYPES[$mime]) || ! in_array($extension, self::TYPES[$mime], true)) {
                throw ValidationException::withMessages(["attachments.{$i}" => 'Allowed files: images (PNG, JPEG, GIF, WebP), PDF, text, CSV, log and ZIP.']);
            }
            $scanner = config('cloud-platform.helpdesk.scanner');
            $reason = is_string($scanner) && $scanner !== '' && ($impl = app($scanner)) instanceof AttachmentScanner ? $impl->scan((string) $file->getRealPath()) : null;
            if ($reason !== null) {
                throw ValidationException::withMessages(["attachments.{$i}" => "The file was refused: {$reason}"]);
            }
        }
    }

    /** @param  list<UploadedFile>  $files */
    public static function store(TicketMessage $message, array $files): void
    {
        foreach ($files as $file) {
            $path = "helpdesk/{$message->tenant_id}/{$message->ticket_id}/".Str::uuid7()->toString();
            Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));
            TicketAttachment::query()->create([
                'ticket_id' => $message->ticket_id, 'message_id' => $message->id, 'filename' => self::filename($file->getClientOriginalName()),
                'mime' => self::detect($file), 'size' => (int) $file->getSize(), 'path' => $path,
                'sha256' => (string) hash_file('sha256', (string) $file->getRealPath()), 'created_at' => Date::now(),
            ]);
        }
    }

    private static function detect(UploadedFile $file): string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file((string) $file->getRealPath());

        return is_string($mime) ? $mime : 'application/octet-stream';
    }

    private static function filename(string $name): string
    {
        $name = (string) preg_replace('/[\x00-\x1F\x7F"\\\\\/:*?<>|]+/u', '_', basename($name));

        return Str::limit($name === '' ? 'attachment' : $name, 190, '');
    }
}
