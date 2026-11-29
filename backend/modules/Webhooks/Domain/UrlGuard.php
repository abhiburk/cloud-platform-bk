<?php

declare(strict_types=1);

namespace Modules\Webhooks\Domain;

use Illuminate\Validation\ValidationException;

/**
 * Keeps webhooks from reaching internal systems (SSRF): https only, no credentials in the URL, no localhost, private,
 * link-local, loopback, carrier-grade NAT or metadata addresses — checked for literal IPs and for what the name
 * resolves to, at creation and before every delivery.
 */
final class UrlGuard
{
    public static function assertPublic(string $url): void
    {
        $parts = parse_url($url);
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw ValidationException::withMessages(['url' => 'Use a public https:// address without credentials.']);
        }
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.internal') || str_ends_with($host, '.local')) {
            throw ValidationException::withMessages(['url' => 'Internal addresses cannot receive webhooks.']);
        }
        $ips = filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false ? [trim($host, '[]')] : self::resolve($host);
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false || self::special($ip)) {
                throw ValidationException::withMessages(['url' => 'This address points to a private or reserved network and cannot receive webhooks.']);
            }
        }
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        if (! config()->boolean('cloud-platform.webhooks.resolve_dns', true)) {
            return [];
        }
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        $ips = [];
        foreach (is_array($records) ? $records : [] as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if (is_string($ip)) {
                $ips[] = $ip;
            }
        }
        if ($ips === []) {
            throw ValidationException::withMessages(['url' => 'This address cannot be resolved.']);
        }

        return $ips;
    }

    /** Ranges filter_var does not cover: carrier-grade NAT, IPv4-mapped IPv6, unique-local IPv6. */
    private static function special(string $ip): bool
    {
        if (str_starts_with($ip, '100.') && (int) explode('.', $ip)[1] >= 64 && (int) explode('.', $ip)[1] <= 127) {
            return true;
        }
        $lower = strtolower($ip);

        return str_starts_with($lower, '::ffff:') || str_starts_with($lower, 'fc') || str_starts_with($lower, 'fd') || $lower === '::1';
    }
}
