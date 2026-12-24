<?php

namespace Abather\ModelNotification\Support;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;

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

    /**
     * The receiver class name, falling back to the configured default when none is given.
     */
    public static function receiver(Model|string|null $receiver): string
    {
        if ($receiver instanceof Model) {
            return get_class($receiver);
        }

        return filled($receiver) ? $receiver : (string) config('model-notification.default_receiver');
    }
}
