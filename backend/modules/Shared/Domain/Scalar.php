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

    public static function nullableString(mixed $value): ?string
    {
        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }
}
