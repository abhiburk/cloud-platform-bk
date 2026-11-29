<?php

declare(strict_types=1);

namespace Modules\Billing\Infrastructure\CloudBill;

/**
 * `CloudBill-Signature: t=<unix>,v1=<hex HMAC-SHA256(secret, "<t>.<raw body>")>` — two v1 values during secret
 * rotation; any may match. Timestamps outside ±5 minutes are rejected (replay protection; the inbox de-duplicates).
 */
final class CloudBillSignature
{
    public const TOLERANCE_SECONDS = 300;

    public static function valid(string $header, string $rawBody, string $secret, int $now): bool
    {
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && $value !== '') {
                $signatures[] = $value;
            }
        }
        if ($timestamp === null || $signatures === [] || $secret === '' || abs($now - $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }
        $expected = hash_hmac('sha256', "{$timestamp}.{$rawBody}", $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    /** For tests and the connection check: the header CloudBill would send. */
    public static function sign(string $rawBody, string $secret, int $timestamp): string
    {
        return "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$rawBody}", $secret);
    }
}
