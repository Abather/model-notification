<?php

namespace Abather\ModelNotification\Support;

use BackedEnum;

final class Normalizer
{
    /**
     * Unwrap backed enums to their scalar value, leaving everything else untouched.
     */
    public static function value(mixed $value): mixed
    {
        return $value instanceof BackedEnum ? (string) $value->value : $value;
    }

    /**
     * Unwrap backed enums to a string.
     */
    public static function string(mixed $value): string
    {
        return (string) self::value($value);
    }
}
