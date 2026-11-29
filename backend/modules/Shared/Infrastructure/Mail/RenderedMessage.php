<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** An email rendered before it was queued (tenant templates, Phase 17): HTML plus plain-text part. */
final class RenderedMessage extends Mailable
{
    public function __construct(
        private readonly string $subjectLine,
        private readonly string $htmlBody,
        private readonly string $textBody,
        private readonly ?string $fromAddress,
        private readonly ?string $fromName,
        private readonly ?string $replyToAddress,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: $this->fromAddress === null ? null : new Address($this->fromAddress, $this->fromName),
            replyTo: $this->replyToAddress === null ? [] : [new Address($this->replyToAddress)],
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->htmlBody, text: 'shared::mail.text', with: ['text' => $this->textBody]);
    }
}
