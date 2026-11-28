<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Brand;

/**
 * The installation's product brand (ADR-0025). Everything a person sees as the product name, logo or credit comes
 * from here, never from code: clients white-label by configuration. Default brand: Jeev Cloud. Tenants override it
 * for their portal and emails with their own branding (Phase 16).
 *
 * Technical identifiers (namespaces, config keys, commands, prefixes, headers, error codes) stay "cloud-platform"
 * and never follow the brand.
 */
final class Brand
{
    public function name(): string
    {
        return config()->string('app.name', 'Jeev Cloud');
    }

    public function logoUrl(): ?string
    {
        return self::nullable(config('cloud-platform.brand.logo_url'));
    }

    public function faviconUrl(): ?string
    {
        return self::nullable(config('cloud-platform.brand.favicon_url'));
    }

    /** Validated `#rrggbb`, or null for shadcn's default Neutral theme; nothing else can pass, so no CSS injection. */
    public function primaryColor(): ?string
    {
        $color = config('cloud-platform.brand.primary_color');

        return is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/D', $color) === 1 ? strtolower($color) : null;
    }

    /** light | dark | system */
    public function defaultTheme(): string
    {
        $theme = config('cloud-platform.brand.default_theme');

        return in_array($theme, ['light', 'dark', 'system'], true) ? $theme : 'light';
    }

    /** "Powered by Jeev" unless the installation removed it (a licence entitlement from Phase 22). */
    public function poweredBy(): ?string
    {
        return config('cloud-platform.brand.show_powered_by', true) === false ? null : 'Powered by '.config()->string('cloud-platform.brand.vendor', 'Jeev');
    }

    private static function nullable(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
