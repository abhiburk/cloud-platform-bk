<?php

declare(strict_types=1);

namespace Modules\Platform\Domain\Branding;

/** The closed set of things a tenant may brand (WHITE_LABEL_AND_TENANT_BRANDING.md §2). */
final class BrandingOptions
{
    public const BASE_COLORS = ['neutral' => 'Neutral', 'stone' => 'Stone', 'zinc' => 'Zinc', 'gray' => 'Gray', 'slate' => 'Slate'];

    public const RADII = ['none' => 'None', 'small' => 'Small', 'medium' => 'Medium', 'large' => 'Large'];

    public const FONTS = ['default' => 'System (shadcn default)', 'inter' => 'Inter', 'ibm-plex-sans' => 'IBM Plex Sans', 'source-sans-3' => 'Source Sans 3', 'noto-sans' => 'Noto Sans'];

    public const THEME_MODES = ['system' => 'Follow the system', 'light' => 'Light', 'dark' => 'Dark'];

    public const LOGIN_VARIANTS = [
        'login-02' => 'Two columns with image (login-02)',
        'login-01' => 'Centred card (login-01)',
        'login-03' => 'Card on muted background with logo (login-03)',
        'login-04' => 'Card with image (login-04)',
    ];

    /** Portal sections, in their default order. */
    public const SECTIONS = ['dashboard' => 'Dashboard', 'compute' => 'Virtual machines', 'volumes' => 'Storage', 'networking' => 'Networking',
        'catalog' => 'Service catalog', 'orders' => 'Orders', 'billing' => 'Billing', 'team' => 'Team', 'support' => 'Support', 'developer' => 'Developer (API keys, webhooks)'];

    /** Dashboard widgets, in their default order. */
    public const WIDGETS = ['resources' => 'Resource summary', 'usage' => 'Usage this month', 'orders' => 'Recent orders', 'billing' => 'Billing', 'support' => 'Support and contact'];

    public const ASSETS = ['logo_light' => 'Logo (light)', 'logo_dark' => 'Logo (dark)', 'favicon' => 'Favicon', 'login_image' => 'Login image'];

    /**
     * Normalises an ordered [{key, visible}] list against the known keys: unknown dropped, missing appended visible.
     *
     * @param  array<string, string>  $known
     * @return list<array{key: string, visible: bool}>
     */
    public static function ordered(mixed $items, array $known): array
    {
        $result = [];
        foreach (is_array($items) ? $items : [] as $item) {
            $key = is_array($item) && is_string($item['key'] ?? null) ? $item['key'] : null;
            if ($key !== null && isset($known[$key]) && ! isset($result[$key])) {
                $result[$key] = ['key' => $key, 'visible' => (bool) ($item['visible'] ?? true)];
            }
        }
        foreach (array_keys($known) as $key) {
            $result[$key] ??= ['key' => $key, 'visible' => true];
        }

        return array_values($result);
    }
}
