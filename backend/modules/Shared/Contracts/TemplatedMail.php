<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

/**
 * Tenant email (Phase 17): a template from the catalogue, rendered with approved variables in the tenant's branded
 * layout, queued through the outbox with delivery tracking. Call inside the transaction of the change that causes it.
 */
interface TemplatedMail
{
    /**
     * @param  array<string, scalar|null>  $variables  only the template's approved variables are used, all HTML-escaped
     * @return string|null the delivery id, or null when the tenant disabled this template
     */
    public function send(string $template, string $recipient, array $variables, ?string $locale = null, ?string $customerId = null): ?string;

    /**
     * Delivers content another system rendered (e.g. billing's financial notices), as plain text in the branded layout.
     *
     * @return string the delivery id
     */
    public function relay(string $source, string $recipient, string $subject, string $text, ?string $customerId = null): string;
}
