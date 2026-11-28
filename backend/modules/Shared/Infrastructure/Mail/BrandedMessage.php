<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Modules\Shared\Infrastructure\Brand\Brand;

/** One transactional email in the brand's layout (logo, name, vendor credit). */
final class BrandedMessage extends Mailable
{
    /** @param  array<string, mixed>  $data */
    public function __construct(private readonly string $contentView, private readonly string $subjectLine, private readonly array $data) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        $brand = app(Brand::class);

        return new Content(view: 'shared::mail.layout', with: [
            ...$this->data,
            'contentView' => $this->contentView,
            'brandName' => $brand->name(),
            'logoUrl' => $brand->logoUrl(),
            'poweredBy' => $brand->poweredBy(),
            'subjectLine' => $this->subjectLine,
        ]);
    }
}
