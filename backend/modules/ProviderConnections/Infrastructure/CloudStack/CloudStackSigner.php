<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Infrastructure\CloudStack;

/**
 * CloudStack API request signing ("Signing API Requests" in the CloudStack developer guide):
 *  1. take every parameter (including apiKey, command, response), sorted by name, case-insensitively;
 *  2. URL-encode each value (space as %20, as Java's URLEncoder does) and join as name=value&…;
 *  3. lower-case the whole string, HMAC-SHA1 it with the secret key, Base64-encode the result.
 */
final class CloudStackSigner
{
    /**
     * Builds the query string to send: the parameters (original case) plus the signature.
     *
     * @param  array<string, string>  $params
     */
    public static function signedQuery(array $params, #[\SensitiveParameter] string $secretKey): string
    {
        ksort($params, SORT_STRING | SORT_FLAG_CASE);

        $pairs = [];
        foreach ($params as $name => $value) {
            $pairs[] = $name.'='.self::encode($value);
        }
        $query = implode('&', $pairs);

        return $query.'&signature='.self::encode(self::signature($query, $secretKey));
    }

    /** Signature over an already sorted and encoded query string. */
    public static function signature(string $encodedSortedQuery, #[\SensitiveParameter] string $secretKey): string
    {
        return base64_encode(hash_hmac('sha1', strtolower($encodedSortedQuery), $secretKey, true));
    }

    public static function encode(string $value): string
    {
        return str_replace('+', '%20', urlencode($value));
    }
}
