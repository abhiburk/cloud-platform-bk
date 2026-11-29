<?php

declare(strict_types=1);

namespace Modules\Notifications\Application;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Notifications\Domain\Models\EmailTemplate;
use Modules\Notifications\Domain\TemplateCatalog;
use Modules\Notifications\Domain\TemplateRenderer;
use Modules\Platform\Contracts\TenantBrand;
use Modules\Shared\Infrastructure\Audit\Audit;

/** Tenant administration of email templates: validated, sanitised, previewed, tested, audited. */
final readonly class EmailTemplates
{
    public function __construct(private TenantMailer $mailer, private TenantBrand $brand, private Audit $audit) {}

    /** @return array{key: string, name: string, category: string, enabled: bool, subject: string, html_body: string, sender_name: string|null, sender_email: string|null, customised: bool, variables: array<string, string>} */
    public function get(string $key): array
    {
        $definition = TemplateCatalog::get($key) ?? abort(404);
        $row = EmailTemplate::query()->where('key', $key)->first();

        return ['key' => $key, 'name' => $definition['name'], 'category' => $definition['category'], 'enabled' => $row->enabled ?? true,
            'subject' => $row->subject ?? $definition['subject'], 'html_body' => $row->html_body ?? $definition['html'],
            'sender_name' => $row?->sender_name, 'sender_email' => $row?->sender_email, 'customised' => $row !== null, 'variables' => TemplateCatalog::variables($key)];
    }

    /** @param  array{enabled?: bool, subject: string, html_body: string, sender_name?: string|null, sender_email?: string|null}  $data */
    public function save(string $key, array $data, ?Authenticatable $actor): EmailTemplate
    {
        $definition = TemplateCatalog::get($key) ?? abort(404);
        $clean = TemplateRenderer::clean($data['subject'], $data['html_body'], TemplateCatalog::variables($key));
        $senderEmail = isset($data['sender_email']) && $data['sender_email'] !== '' ? strtolower(trim($data['sender_email'])) : null;
        TenantMailer::assertSender($senderEmail, $this->brand->forEmail());
        $enabled = in_array($definition['category'], TemplateCatalog::MANDATORY, true) ? true : (bool) ($data['enabled'] ?? true);

        $row = EmailTemplate::query()->firstOrNew(['key' => $key]);
        $row->fill(['enabled' => $enabled, 'subject' => $clean['subject'], 'html_body' => $clean['html'],
            'sender_name' => isset($data['sender_name']) && trim($data['sender_name']) !== '' ? mb_substr(trim($data['sender_name']), 0, 100) : null, 'sender_email' => $senderEmail]);
        $row->version = $row->exists ? $row->version + 1 : 1;
        $row->save();
        $this->audit->record('email_template.updated', $row, ['key' => $key, 'enabled' => $enabled, 'version' => $row->version], $actor);

        return $row;
    }

    public function reset(string $key, ?Authenticatable $actor): void
    {
        $row = EmailTemplate::query()->where('key', $key)->first();
        if ($row !== null) {
            $row->delete();
            $this->audit->record('email_template.reset', $row, ['key' => $key], $actor);
        }
    }

    /**
     * Renders unsaved changes with sample values, for the preview.
     *
     * @return array{subject: string, html: string, text: string}
     */
    public function preview(string $key, string $subject, string $html): array
    {
        $clean = TemplateRenderer::clean($subject, $html, TemplateCatalog::variables($key));

        return $this->mailer->render($key, $clean['subject'], $clean['html'], self::samples($key));
    }

    /** Sends the saved template with sample values to one address (e.g. the staff member's own). */
    public function test(string $key, string $recipient, ?Authenticatable $actor): ?string
    {
        $id = $this->mailer->send($key, $recipient, self::samples($key));
        $this->audit->record('email_template.test_sent', null, ['key' => $key, 'recipient' => $recipient], $actor);

        return $id;
    }

    /** @return array<string, string> */
    public static function samples(string $key): array
    {
        $samples = ['name' => 'Asha Rao', 'action_url' => 'https://portal.example.com/', 'hours' => '72', 'minutes' => '60', 'customer_name' => 'Globex Ltd',
            'order_name' => 'web-1', 'reason' => 'The zone has no capacity right now.', 'resource_name' => 'web-1', 'event' => 'suspended',
            'meter' => 'Running time', 'total' => '742', 'threshold' => '720', 'unit' => 'hours', 'period' => 'November 2026', 'ticket_number' => '1042',
            'ticket_subject' => 'Cannot reach my server', 'message' => 'We restarted the host; please try again.', 'title' => 'Planned maintenance on 5 December'];

        return array_intersect_key($samples, TemplateCatalog::variables($key));
    }
}
