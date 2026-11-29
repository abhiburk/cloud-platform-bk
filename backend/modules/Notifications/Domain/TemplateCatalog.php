<?php

declare(strict_types=1);

namespace Modules\Notifications\Domain;

/**
 * The emails the CMP sends (Phase 17), each with its approved variables and built-in default. Tenants may change
 * subject, body, sender and on/off, never add variables or logic. Financial emails (invoices, payments, dunning) are
 * not here: billing owns them (they arrive through billing's relay, see TemplatedMail::relay).
 */
final class TemplateCatalog
{
    /** Available in every template. */
    public const COMMON = [
        'name' => 'Recipient name',
        'portal_name' => 'Portal name',
        'portal_url' => 'Portal address',
        'support_email' => 'Support email',
    ];

    /** Categories users can choose channels for; `account` is always sent (security). */
    public const CATEGORIES = [
        'account' => 'Account and security',
        'orders' => 'Orders and provisioning',
        'lifecycle' => 'Resource changes',
        'usage' => 'Usage alerts',
        'support' => 'Support tickets',
        'announcements' => 'Announcements',
    ];

    public const MANDATORY = ['account'];

    private const BUTTON = '<p><a href="{{ action_url }}">%s</a></p>';

    /** @return array<string, array{name: string, category: string, variables: array<string, string>, subject: string, html: string}> */
    public static function all(): array
    {
        $button = static fn (string $label): string => sprintf(self::BUTTON, $label);

        return [
            'account.welcome' => ['name' => 'Welcome / invitation', 'category' => 'account',
                'variables' => ['action_url' => 'Link to set the password', 'hours' => 'Hours the link stays valid'],
                'subject' => 'You are invited to {{ portal_name }}',
                'html' => '<p>Hello {{ name }},</p><p>An account was created for you on {{ portal_name }}. Choose a password to sign in. The link works once and expires in {{ hours }} hours.</p>'.$button('Set your password')],
            'account.verify_email' => ['name' => 'Account verification', 'category' => 'account',
                'variables' => ['action_url' => 'Confirmation link'],
                'subject' => 'Confirm your email address',
                'html' => '<p>Hello {{ name }},</p><p>Please confirm that this is your email address for {{ portal_name }}.</p>'.$button('Confirm email address')],
            'account.onboarded' => ['name' => 'Onboarding complete', 'category' => 'account',
                'variables' => ['customer_name' => 'Customer', 'action_url' => 'Link to the portal'],
                'subject' => 'Your {{ portal_name }} account is ready',
                'html' => '<p>Hello,</p><p>Setup for {{ customer_name }} is complete. You can now order and manage services on {{ portal_name }}.</p>'.$button('Open the portal')],
            'account.password_reset' => ['name' => 'Password reset', 'category' => 'account',
                'variables' => ['action_url' => 'Reset link', 'minutes' => 'Minutes the link stays valid'],
                'subject' => 'Reset your {{ portal_name }} password',
                'html' => '<p>Hello {{ name }},</p><p>We received a request to reset the password of your {{ portal_name }} account. The link works once and expires in {{ minutes }} minutes.</p>'.$button('Choose a new password').'<p>If you did not ask for this, you can ignore this email; your password stays the same.</p>'],
            'order.provisioned' => ['name' => 'Provisioning success', 'category' => 'orders',
                'variables' => ['customer_name' => 'Customer', 'order_name' => 'Ordered resource name', 'action_url' => 'Link to the order'],
                'subject' => '{{ order_name }} is ready',
                'html' => '<p>Hello {{ name }},</p><p>Your order <strong>{{ order_name }}</strong> for {{ customer_name }} was provisioned and is ready to use.</p>'.$button('View order')],
            'order.failed' => ['name' => 'Provisioning failure', 'category' => 'orders',
                'variables' => ['customer_name' => 'Customer', 'order_name' => 'Ordered resource name', 'reason' => 'Why it failed', 'action_url' => 'Link to the order'],
                'subject' => 'Your order {{ order_name }} could not be completed',
                'html' => '<p>Hello {{ name }},</p><p>We could not provision <strong>{{ order_name }}</strong> for {{ customer_name }}: {{ reason }}</p><p>Nothing was charged for a failed order. You can retry it or contact {{ support_email }}.</p>'.$button('View order')],
            'resource.lifecycle' => ['name' => 'Resource lifecycle event', 'category' => 'lifecycle',
                'variables' => ['customer_name' => 'Customer', 'resource_name' => 'Resource', 'event' => 'suspended, restored or terminated', 'reason' => 'Explanation', 'action_url' => 'Link to the resource'],
                'subject' => '{{ resource_name }} was {{ event }}',
                'html' => '<p>Hello {{ name }},</p><p><strong>{{ resource_name }}</strong> ({{ customer_name }}) was {{ event }}. {{ reason }}</p>'.$button('View resource')],
            'usage.alert' => ['name' => 'Usage alert', 'category' => 'usage',
                'variables' => ['customer_name' => 'Customer', 'meter' => 'What was measured', 'total' => 'Usage so far', 'threshold' => 'Alert threshold', 'unit' => 'Unit', 'period' => 'Month', 'action_url' => 'Link to the dashboard'],
                'subject' => 'Usage alert: {{ meter }} reached {{ threshold }} {{ unit }}',
                'html' => '<p>Hello {{ name }},</p><p>{{ customer_name }} has used <strong>{{ total }} {{ unit }}</strong> of {{ meter }} in {{ period }}, above your alert of {{ threshold }} {{ unit }}.</p><p>This is technical usage; charges appear on your invoice.</p>'.$button('View usage')],
            'ticket.created' => ['name' => 'Ticket created', 'category' => 'support',
                'variables' => ['ticket_number' => 'Ticket number', 'ticket_subject' => 'Ticket subject', 'action_url' => 'Link to the ticket'],
                'subject' => '[#{{ ticket_number }}] {{ ticket_subject }}',
                'html' => '<p>Hello {{ name }},</p><p>We received your request <strong>#{{ ticket_number }}: {{ ticket_subject }}</strong> and will reply soon.</p>'.$button('View ticket')],
            'ticket.replied' => ['name' => 'Ticket reply', 'category' => 'support',
                'variables' => ['ticket_number' => 'Ticket number', 'ticket_subject' => 'Ticket subject', 'message' => 'The reply', 'action_url' => 'Link to the ticket'],
                'subject' => 'Re: [#{{ ticket_number }}] {{ ticket_subject }}',
                'html' => '<p>Hello {{ name }},</p><p>There is a new reply on <strong>#{{ ticket_number }}</strong>:</p><blockquote>{{ message }}</blockquote>'.$button('Reply')],
            'ticket.resolved' => ['name' => 'Ticket resolved', 'category' => 'support',
                'variables' => ['ticket_number' => 'Ticket number', 'ticket_subject' => 'Ticket subject', 'action_url' => 'Link to the ticket'],
                'subject' => '[#{{ ticket_number }}] resolved: {{ ticket_subject }}',
                'html' => '<p>Hello {{ name }},</p><p>Your request <strong>#{{ ticket_number }}</strong> was marked resolved. Reply if anything is still open.</p>'.$button('View ticket')],
            'announcement' => ['name' => 'Operational announcement', 'category' => 'announcements',
                'variables' => ['title' => 'Announcement title', 'message' => 'Announcement text', 'action_url' => 'Link to the portal'],
                'subject' => '{{ title }}',
                'html' => '<p>Hello {{ name }},</p><p><strong>{{ title }}</strong></p><p>{{ message }}</p>'.$button('Open the portal')],
        ];
    }

    /** @return array{name: string, category: string, variables: array<string, string>, subject: string, html: string}|null */
    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /** @return array<string, string> every variable a template may use */
    public static function variables(string $key): array
    {
        return self::COMMON + (self::get($key)['variables'] ?? []);
    }
}
