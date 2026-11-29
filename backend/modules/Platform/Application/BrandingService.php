<?php

declare(strict_types=1);

namespace Modules\Platform\Application;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Platform\Domain\Branding\BrandingOptions;
use Modules\Platform\Domain\Branding\Color;
use Modules\Platform\Domain\Models\Tenant;
use Modules\Platform\Domain\Models\TenantAsset;
use Modules\Platform\Domain\Models\TenantBranding;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Infrastructure\Audit\Audit;
use Modules\Shared\Infrastructure\Brand\Brand;

/**
 * Tenant branding (Phase 16, ADR-0027): a closed set of validated values, colours checked for contrast and turned
 * into OKLCH tokens once on save, raster images re-encoded. No CSS, HTML, SVG or script ever comes from a tenant.
 */
final readonly class BrandingService
{
    private const MAX_UPLOAD = 2 * 1024 * 1024;

    private const MAGIC = ['png' => "\x89PNG\r\n\x1a\n", 'jpeg' => "\xFF\xD8\xFF", 'ico' => "\x00\x00\x01\x00"];

    public function __construct(private Audit $audit, private TenantContext $tenant, private Brand $brand) {}

    public function current(): TenantBranding
    {
        return TenantBranding::query()->first() ?? new TenantBranding;
    }

    /** @param  array<string, mixed>  $data */
    public function save(array $data, ?Authenticatable $actor): TenantBranding
    {
        $url = ['nullable', 'url:https', 'max:500'];
        $clean = Validator::make($data, [
            'portal_name' => ['nullable', 'string', 'max:60'],
            'short_name' => ['nullable', 'string', 'max:20'],
            'base_color' => ['required', Rule::in(array_keys(BrandingOptions::BASE_COLORS))],
            'primary_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'radius' => ['required', Rule::in(array_keys(BrandingOptions::RADII))],
            'font' => ['required', Rule::in(array_keys(BrandingOptions::FONTS))],
            'theme_mode' => ['required', Rule::in(array_keys(BrandingOptions::THEME_MODES))],
            'allow_mode_switch' => ['boolean'],
            'login_variant' => ['required', Rule::in(array_keys(BrandingOptions::LOGIN_VARIANTS))],
            'login_headline' => ['nullable', 'string', 'max:120'],
            'login_subtext' => ['nullable', 'string', 'max:300'],
            'navigation' => ['nullable', 'array'],
            'dashboard' => ['nullable', 'array'],
            'support_email' => ['nullable', 'email', 'max:254'],
            'support_phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+()\-. ]+$/'],
            'support_hours' => ['nullable', 'string', 'max:120'],
            'support_url' => $url, 'status_url' => $url, 'terms_url' => $url, 'privacy_url' => $url, 'aup_url' => $url,
            'legal_name' => ['nullable', 'string', 'max:200'],
            'legal_address' => ['nullable', 'string', 'max:500'],
        ])->validate();

        /** @var array<string, mixed> $clean */
        $primary = is_string($clean['primary_color'] ?? null) ? strtolower($clean['primary_color']) : null;
        $clean['primary_color'] = $primary;
        $clean['primary_tokens'] = $primary === null ? null : self::primaryTokens($primary);
        $clean['navigation'] = BrandingOptions::ordered($clean['navigation'] ?? null, BrandingOptions::SECTIONS);
        $clean['dashboard'] = BrandingOptions::ordered($clean['dashboard'] ?? null, BrandingOptions::WIDGETS);
        $clean['allow_mode_switch'] = (bool) ($clean['allow_mode_switch'] ?? true);

        $branding = $this->current();
        $branding->fill($clean);
        $changed = array_keys($branding->getDirty());
        if ($changed !== []) {
            $branding->version = $branding->exists ? $branding->version + 1 : 1;
            $branding->save();
            $this->audit->record('branding.updated', $branding, ['changed' => $changed], $actor);
        }

        return $branding;
    }

    /** Re-encodes and stores an uploaded raster image; anything that is not PNG, JPEG, WebP or ICO is refused. */
    public function storeAsset(string $kind, string $bytes, ?Authenticatable $actor): TenantAsset
    {
        if (! isset(BrandingOptions::ASSETS[$kind])) {
            throw ValidationException::withMessages([$kind => 'Unknown image.']);
        }
        if ($bytes === '' || strlen($bytes) > self::MAX_UPLOAD) {
            throw ValidationException::withMessages([$kind => 'Images must be at most 2 MB.']);
        }
        $format = self::format($bytes) ?? throw ValidationException::withMessages([$kind => 'Upload a PNG, JPEG, WebP or ICO image. SVG is not accepted.']);

        $image = new \Imagick;
        $image->setResourceLimit(\Imagick::RESOURCETYPE_MEMORY, 256 * 1024 * 1024);
        try {
            $image->readImageBlob($bytes, "{$format}:upload"); // the decoder is chosen from the verified magic bytes, never the name
        } catch (\ImagickException) {
            throw ValidationException::withMessages([$kind => 'The image could not be read.']);
        }
        $image->setIteratorIndex(0);
        if ($image->getImageWidth() > 4096 || $image->getImageHeight() > 4096) {
            throw ValidationException::withMessages([$kind => 'Images must be at most 4096 × 4096 pixels.']);
        }
        $image = $image->getImage(); // first frame only (ICO, animated images)
        $image->stripImage();
        [$maxWidth, $maxHeight] = match ($kind) {
            'favicon' => [256, 256],
            'login_image' => [2400, 2400],
            default => [2048, 512],
        };
        if ($image->getImageWidth() > $maxWidth || $image->getImageHeight() > $maxHeight) {
            $image->thumbnailImage($maxWidth, $maxHeight, true);
        }
        [$ext, $mime] = $kind === 'login_image' ? ['webp', 'image/webp'] : ['png', 'image/png'];
        $image->setImageFormat($ext);
        if ($ext === 'webp') {
            $image->setImageCompressionQuality(85);
        }
        $encoded = $image->getImageBlob();
        $sha = hash('sha256', $encoded);
        $path = "branding/{$this->tenant->tenantId()}/{$kind}-{$sha}.{$ext}";
        Storage::disk('local')->put($path, $encoded);

        return DB::transaction(function () use ($kind, $path, $mime, $encoded, $image, $sha, $actor): TenantAsset {
            $previous = TenantAsset::query()->where('kind', $kind)->first();
            $asset = TenantAsset::query()->updateOrCreate(['kind' => $kind], [
                'path' => $path, 'mime' => $mime, 'size' => strlen($encoded), 'width' => $image->getImageWidth(), 'height' => $image->getImageHeight(), 'sha256' => $sha,
            ]);
            if ($previous !== null && $previous->path !== $path) {
                DB::afterCommit(static fn () => Storage::disk('local')->delete($previous->path));
            }
            $this->bump();
            $this->audit->record('branding.asset_uploaded', $asset, ['kind' => $kind, 'sha256' => $sha], $actor);

            return $asset;
        });
    }

    public function removeAsset(string $kind, ?Authenticatable $actor): void
    {
        $asset = TenantAsset::query()->where('kind', $kind)->first();
        if ($asset === null) {
            return;
        }
        $asset->delete();
        Storage::disk('local')->delete($asset->path);
        $this->bump();
        $this->audit->record('branding.asset_removed', $asset, ['kind' => $kind], $actor);
    }

    /** @return array<string, mixed> what GET /portal/config serves */
    public function portalConfig(): array
    {
        $tenant = Tenant::query()->findOrFail($this->tenant->tenantId());
        $b = $this->current();
        $assets = TenantAsset::query()->get()->keyBy('kind');
        $asset = static fn (string $kind): ?string => isset($assets[$kind]) ? $assets[$kind]->url() : null;
        $visible = static fn (?array $items, string $list): array => array_values(array_column(array_filter(
            BrandingOptions::ordered($items, $list === 'sections' ? BrandingOptions::SECTIONS : BrandingOptions::WIDGETS), static fn (array $i): bool => $i['visible']), 'key'));

        return [
            'object' => 'portal_config',
            'name' => $b->portal_name ?? $tenant->name,
            'short_name' => $b->short_name,
            'product_name' => $this->brand->name(),
            'powered_by' => $this->brand->poweredBy(),
            'logo' => ['light' => $asset('logo_light') ?? $this->brand->logoUrl(), 'dark' => $asset('logo_dark') ?? $asset('logo_light') ?? $this->brand->logoUrl()],
            'favicon_url' => $asset('favicon') ?? $this->brand->faviconUrl(),
            'theme' => [
                'base_color' => $b->base_color,
                'primary' => $b->primary_tokens ?? self::legacyPrimary($this->brand->primaryColor()),
                'radius' => $b->radius,
                'font' => $b->font,
                'default_mode' => $b->exists ? $b->theme_mode : $this->brand->defaultTheme(),
                'allow_mode_switch' => $b->allow_mode_switch,
            ],
            'login' => ['variant' => $b->login_variant, 'headline' => $b->login_headline, 'subtext' => $b->login_subtext, 'image_url' => $asset('login_image')],
            'navigation' => $visible($b->navigation, 'sections'),
            'dashboard' => $visible($b->dashboard, 'widgets'),
            'support' => ['email' => $b->support_email, 'phone' => $b->support_phone, 'hours' => $b->support_hours, 'url' => $b->support_url, 'status_url' => $b->status_url],
            'legal' => ['name' => $b->legal_name, 'address' => $b->legal_address, 'terms_url' => $b->terms_url, 'privacy_url' => $b->privacy_url, 'aup_url' => $b->aup_url],
            'version' => $b->version,
        ];
    }

    /**
     * Tokens for both modes from one brand colour. Light: the colour itself, refused below 3:1 against the white page
     * (WCAG AA for components). Dark: lightened until it reaches 3:1 against the dark page. Foregrounds are white or
     * black, whichever contrasts more (always ≥ 4.5:1).
     *
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    public static function primaryTokens(string $hex): array
    {
        $white = Color::hex('#ffffff');
        $color = Color::hex($hex);
        $ratio = $color->contrast($white);
        if ($ratio < 3.0) {
            throw ValidationException::withMessages(['primary_color' => sprintf('%s on the white page background has a contrast of %.1f:1; it needs at least 3:1 to be visible. Choose a darker or more saturated colour.', $hex, $ratio)]);
        }
        $darkPage = Color::hex('#0a0a0a');
        [$l, $c, $h] = $color->toOklch();
        $dark = $color;
        while ($dark->contrast($darkPage) < 3.0 && $l < 0.95) {
            $l += 0.02;
            $dark = Color::oklch($l, $c, $h);
        }

        return ['light' => self::tokens($color), 'dark' => self::tokens($dark)];
    }

    /** @return array<string, string> */
    private static function tokens(Color $color): array
    {
        $white = Color::hex('#ffffff');
        $black = Color::hex('#000000');
        $foreground = $color->contrast($white) >= $color->contrast($black) ? 'oklch(0.985 0 0)' : 'oklch(0.145 0 0)';

        return ['primary' => $color->css(), 'primary-foreground' => $foreground, 'ring' => $color->css(), 'sidebar-primary' => $color->css(),
            'sidebar-primary-foreground' => $foreground, 'sidebar-ring' => $color->css(), 'chart-1' => $color->css()];
    }

    /** @return array{light: array<string, string>, dark: array<string, string>}|null the installation colour (ADR-0025) */
    private static function legacyPrimary(?string $hex): ?array
    {
        try {
            return $hex === null ? null : self::primaryTokens(strtolower($hex));
        } catch (ValidationException) {
            return null;
        }
    }

    private static function format(string $bytes): ?string
    {
        foreach (self::MAGIC as $format => $magic) {
            if (str_starts_with($bytes, $magic)) {
                return $format;
            }
        }

        return substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP' ? 'webp' : null;
    }

    private function bump(): void
    {
        $branding = $this->current();
        $branding->version = $branding->exists ? $branding->version + 1 : 1;
        $branding->save();
    }
}
