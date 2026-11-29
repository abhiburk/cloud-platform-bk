<?php

declare(strict_types=1);

namespace Modules\Shared\Domain;

/**
 * Removes secrets from text and data before it is shown to operators (Phase 19): API keys and tokens, webhook
 * secrets, bearer and basic credentials, passwords and keys in URLs, query strings or key/value text, and every
 * value under a sensitive-looking key. Errors stay readable; credentials never appear.
 */
final class Redactor
{
    private const MASK = '[redacted]';

    private const SENSITIVE_KEY = '/pass(word|wd)?|secret|token|api[_-]?key|apikey|credential|authori[sz]ation|signature|private|cookie|session|^key$|_key$/i';

    private const PATTERNS = [
        '/\b(cbk|whsec|sk|pk|rk)_(live_|test_)?[A-Za-z0-9_\-]{8,}/' => self::MASK,
        '/\bcpk_[A-Za-z0-9]{20,}/' => self::MASK,   // portal API keys
        '/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/=\-]{8,}/i' => '$1 '.self::MASK,
        '#(://[^:/\s@]+:)[^@\s]+@#' => '$1'.self::MASK.'@',
        '/\b(password|passwd|pwd|secret|token|api[_-]?key|apikey|signature|secretkey|access[_-]?key)(\s*[=:]\s*"?|"\s*:\s*")([^\s&"\',;]+)/i' => '$1$2'.self::MASK,
        '/\beyJ[A-Za-z0-9_\-]{10,}\.[A-Za-z0-9_\-]{10,}\.[A-Za-z0-9_\-]{10,}/' => self::MASK,   // JWTs
    ];

    public static function text(?string $text, int $limit = 2000): string
    {
        if ($text === null || $text === '') {
            return '';
        }
        $clean = (string) preg_replace(array_keys(self::PATTERNS), array_values(self::PATTERNS), $text);

        return mb_strlen($clean) > $limit ? mb_substr($clean, 0, $limit).'…' : $clean;
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public static function data(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $out[$key] = match (true) {
                is_string($key) && preg_match(self::SENSITIVE_KEY, $key) === 1 => self::MASK,
                is_array($value) => self::data($value),
                is_string($value) => self::text($value, 500),
                default => $value,
            };
        }

        return $out;
    }
}
