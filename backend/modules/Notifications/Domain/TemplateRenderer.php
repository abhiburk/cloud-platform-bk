<?php

declare(strict_types=1);

namespace Modules\Notifications\Domain;

use Illuminate\Validation\ValidationException;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Safe template rendering (Phase 17). Templates are data, never code: the only syntax is `{{ variable }}` from the
 * template's approved list; values are always HTML-escaped; the HTML itself passes an allow-list sanitiser (no
 * script, style, event handlers, forms, iframes; links http/https/mailto; images https only). No Blade, no PHP, no
 * expressions, no loops: nothing a tenant writes is executed.
 */
final class TemplateRenderer
{
    private const PLACEHOLDER = '/\{\{\s*([a-z][a-z0-9_]*)\s*\}\}/';

    /**
     * Validates and cleans a template for storage; refuses unknown variables.
     *
     * @param  array<string, string>  $allowed
     * @return array{subject: string, html: string}
     */
    public static function clean(string $subject, string $html, array $allowed): array
    {
        $unknown = array_diff(array_merge(self::names($subject), self::names($html)), array_keys($allowed));
        if ($unknown !== []) {
            throw ValidationException::withMessages(['html_body' => 'Unknown variable(s): '.implode(', ', array_map(static fn (string $v): string => "{{ {$v} }}", array_unique($unknown))).'. Use only the listed variables.']);
        }
        if (str_contains($subject, "\n") || str_contains($subject, "\r")) {
            throw ValidationException::withMessages(['subject' => 'The subject must be one line.']);
        }

        return ['subject' => trim($subject), 'html' => self::sanitize($html)];
    }

    /**
     * @param  array<string, scalar|null>  $values
     * @return array{subject: string, html: string, text: string}
     */
    public static function render(string $subject, string $html, array $values): array
    {
        $html = self::sanitize($html); // again at send time: stored templates are never trusted blindly
        $value = static fn (array $m): string => is_scalar($v = $values[is_string($m[1] ?? null) ? $m[1] : ''] ?? '') ? (string) $v : '';
        $escaped = static fn (array $m): string => htmlspecialchars($value($m), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = static fn (array $m): string => str_replace(["\r", "\n"], ' ', $value($m));
        $body = (string) preg_replace_callback(self::PLACEHOLDER, $escaped, $html);

        return [
            'subject' => mb_substr(trim((string) preg_replace_callback(self::PLACEHOLDER, $plain, $subject)), 0, 250),
            'html' => $body,
            'text' => self::text($body),
        ];
    }

    /** @return list<string> */
    private static function names(string $template): array
    {
        preg_match_all(self::PLACEHOLDER, $template, $m);
        // Anything that looks like template syntax but is not a plain variable is refused too ({{ a.b }}, {% %}, {!! !!}).
        if (preg_match('/\{\{(?!\s*[a-z][a-z0-9_]*\s*\}\})|\{%|\{!!|<\?/i', $template) === 1) {
            throw ValidationException::withMessages(['html_body' => 'Only {{ variable }} placeholders are allowed: no expressions, filters or code.']);
        }

        return $m[1];
    }

    private static function sanitize(string $html): string
    {
        // Placeholders must survive inside href/src: swap them for inert tokens, sanitise, swap back.
        $tokens = [];
        $html = (string) preg_replace_callback(self::PLACEHOLDER, static function (array $m) use (&$tokens): string {
            $token = 'cpvar-'.$m[1].'-'.count($tokens);
            $tokens[$token] = '{{ '.$m[1].' }}';

            return $token;
        }, $html);

        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->allowMediaSchemes(['https'])
            ->allowRelativeLinks()
            ->allowAttribute('href', ['a'])
            ->allowAttribute('src', ['img'])
            ->allowAttribute('alt', ['img'])
            ->allowAttribute('width', ['img', 'table', 'td'])
            ->allowAttribute('height', ['img'])
            ->dropElement('style')
            ->withMaxInputLength(100_000);
        $clean = (new HtmlSanitizer($config))->sanitize($html);

        return strtr($clean, $tokens);
    }

    private static function text(string $html): string
    {
        $html = (string) preg_replace('/<a [^>]*href="([^"]+)"[^>]*>(.*?)<\/a>/i', '$2 ($1)', $html);
        $html = (string) preg_replace('/<\/(p|div|h[1-6]|li|blockquote|tr)>|<br\s*\/?>/i', "\n", $html);

        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
