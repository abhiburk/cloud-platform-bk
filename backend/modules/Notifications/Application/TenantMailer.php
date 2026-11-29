<?php

declare(strict_types=1);

namespace Modules\Notifications\Application;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Notifications\Domain\Models\EmailTemplate;
use Modules\Notifications\Domain\TemplateCatalog;
use Modules\Notifications\Domain\TemplateRenderer;
use Modules\Platform\Contracts\EmailBrand;
use Modules\Platform\Contracts\TenantBrand;
use Modules\Shared\Contracts\TemplatedMail;
use Modules\Shared\Infrastructure\Mail\EmailDelivery;
use Modules\Shared\Infrastructure\Outbox\Outbox;

/**
 * Tenant email (Phase 17, ADR-0035): catalogue template (or the tenant's sanitised version) rendered with approved,
 * escaped variables, wrapped in the tenant-branded layout, queued through the outbox (retries, delivery status).
 * The rendered message is encrypted in the outbox because it may contain one-time links.
 */
final readonly class TenantMailer implements TemplatedMail
{
    public function __construct(private TenantBrand $brand, private Outbox $outbox) {}

    public function send(string $template, string $recipient, array $variables, ?string $locale = null, ?string $customerId = null): ?string
    {
        $definition = TemplateCatalog::get($template) ?? throw new \InvalidArgumentException("Unknown email template {$template}.");
        $custom = EmailTemplate::query()->where('key', $template)->first();
        if ($custom !== null && ! $custom->enabled) {
            return null;
        }
        $brand = $this->brand->forEmail();
        $rendered = $this->render($template, $custom !== null ? $custom->subject : $definition['subject'], $custom !== null ? $custom->html_body : $definition['html'], $variables, $brand);

        return $this->queue($template, $definition['category'], $recipient, $rendered, $brand, $custom, $customerId);
    }

    public function relay(string $source, string $recipient, string $subject, string $text, ?string $customerId = null): string
    {
        $brand = $this->brand->forEmail();
        $body = '<p>'.nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')).'</p>';
        $subject = mb_substr(str_replace(["\r", "\n"], ' ', $subject), 0, 250);

        return $this->queue("relay:{$source}", 'billing', $recipient, ['subject' => $subject, 'html' => $body, 'text' => $text], $brand, null, $customerId);
    }

    /**
     * Renders with sample or given values, for previews and test emails too.
     *
     * @param  array<string, scalar|null>  $variables
     * @return array{subject: string, html: string, text: string}
     */
    public function render(string $template, string $subject, string $html, array $variables, ?EmailBrand $brand = null): array
    {
        $brand ??= $this->brand->forEmail();
        $values = array_intersect_key($variables + ['portal_name' => $brand->name, 'portal_url' => $brand->portalUrl, 'support_email' => $brand->supportEmail], TemplateCatalog::variables($template));
        $rendered = TemplateRenderer::render($subject, $html, $values);
        $rendered['html'] = view('notifications::mail.layout', ['brand' => $brand, 'subject' => $rendered['subject'], 'body' => $rendered['html']])->render();

        return $rendered;
    }

    /** Sender addresses must be on the installation's mail domain or one of the tenant's verified domains (SPF/DMARC). */
    public static function assertSender(?string $email, EmailBrand $brand): void
    {
        if ($email === null || $email === '') {
            return;
        }
        $domain = Str::lower(Str::after($email, '@'));
        $allowed = array_filter([Str::lower(Str::after(config()->string('mail.from.address', ''), '@')), ...array_map(Str::lower(...), $brand->verifiedHostnames)]);
        foreach ($allowed as $host) {
            if ($domain === $host || str_ends_with($host, ".{$domain}") || str_ends_with($domain, ".{$host}")) {
                return;
            }
        }
        throw ValidationException::withMessages(['sender_email' => 'Use an address on '.implode(', ', $allowed).' (a domain this installation may send for).']);
    }

    /** @param  array{subject: string, html: string, text: string}  $rendered */
    private function queue(string $template, string $category, string $recipient, array $rendered, EmailBrand $brand, ?EmailTemplate $custom, ?string $customerId): string
    {
        $fromAddress = $custom?->sender_email ?: null;
        $fromName = $custom?->sender_name ?: $brand->name;
        $delivery = EmailDelivery::query()->create([
            'template' => Str::limit($template, 100, ''),
            'recipient' => $recipient,
            'subject' => Str::limit($rendered['subject'], 250, ''),
            'status' => 'queued',
            'category' => $category,
            'customer_id' => $customerId,
            'sender' => Str::limit(trim($fromName.' <'.($fromAddress ?? config()->string('mail.from.address', '')).'>'), 400, ''),
        ]);
        $this->outbox->record('mail.send', 'email_delivery', $delivery->id, "mail:{$delivery->id}", [
            'delivery_id' => $delivery->id,
            'rendered' => true,
            'data' => Crypt::encryptString((string) json_encode([
                'html' => $rendered['html'], 'text' => $rendered['text'], 'from_address' => $fromAddress ?? config('mail.from.address'),
                'from_name' => $fromName, 'reply_to' => $brand->supportEmail,
            ])),
        ]);

        return $delivery->id;
    }
}
