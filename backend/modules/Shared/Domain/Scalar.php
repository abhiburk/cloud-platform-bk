<?php

declare(strict_types=1);

namespace Modules\Shared\Domain;

/** Narrows mixed input (form data, config, rows) to scalars without silent casts of arrays or objects. */
final class Scalar
{
    public static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * The string items of a list or collection, re-indexed.
     *
     * @param  iterable<mixed>  $values
     * @return list<string>
     */
    public static function strings(iterable $values): array
    {
        $strings = [];
        foreach ($values as $value) {
            if (is_string($value)) {
                $strings[] = $value;
            }
        }

        return $strings;
    }

    /**
     * The string-keyed entries of an array (e.g. a form's nested data); anything else becomes [].
     *
     * @return array<string, mixed>
     */
    public static function map(mixed $value): array
    {
        $map = [];
        foreach (is_array($value) ? $value : [] as $key => $item) {
            if (is_string($key)) {
                $map[$key] = $item;
            }
        }

        return $map;
    }

    public static function nullableString(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    /**
     * A non-negative decimal string for bcmath (never a float), or the fallback when the value is not one.
     *
     * @return numeric-string
     */
    public static function decimal(mixed $value, string $fallback = '0'): string
    {
        $string = is_scalar($value) ? trim((string) $value) : '';

        if (preg_match('/^\d+(\.\d+)?$/D', $string) === 1 && is_numeric($string)) {
            return $string;
        }

        return is_numeric($fallback) ? $fallback : '0';
    }

    public static function int(mixed $value, int $fallback = 0): int
    {
        return is_numeric($value) ? (int) $value : $fallback;
    }
}
