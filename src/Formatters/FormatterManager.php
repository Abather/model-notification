<?php

namespace Abather\ModelNotification\Formatters;

use Abather\ModelNotification\Support\VariableExpression;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;

class FormatterManager
{
    /**
     * Formatters available out of the box.
     */
    public const BUILT_IN = ['currency', 'date', 'number', 'truncate'];

    /**
     * @var array<string, callable>
     */
    protected array $custom = [];

    /**
     * Register a custom formatter: fn(mixed $value, array $arguments): mixed.
     */
    public function register(string $name, callable $formatter): static
    {
        $this->custom[$name] = $formatter;

        return $this;
    }

    /**
     * Check whether a formatter exists on this manager.
     */
    public function has(string $name): bool
    {
        return isset($this->custom[$name]) || static::isKnown($name);
    }

    /**
     * Check whether a formatter is built in or callable from config.
     */
    public static function isKnown(string $name): bool
    {
        if (in_array($name, self::BUILT_IN, true)) {
            return true;
        }

        return is_callable(config("model-notification.formatters.{$name}"));
    }

    /**
     * Apply every formatter attached to a variable expression, left to right.
     */
    public function apply(string $expression, mixed $value): mixed
    {
        [, $formatters] = VariableExpression::parse($expression);

        foreach ($formatters as $segment) {
            $value = $this->applyFormatter($segment, $value);
        }

        return $value;
    }

    /**
     * Apply a single "name:arg:arg" formatter segment.
     */
    public function applyFormatter(string $segment, mixed $value): mixed
    {
        $segment = trim($segment);

        if ($segment === '') {
            throw new InvalidArgumentException('Empty formatter name');
        }

        [$name, $argumentString] = array_pad(explode(':', $segment, 2), 2, '');
        $name = trim($name);

        if ($name === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new InvalidArgumentException("Invalid formatter name '{$name}'");
        }

        $arguments = $argumentString === '' ? [] : array_map('trim', explode(':', $argumentString));

        if (isset($this->custom[$name])) {
            return ($this->custom[$name])($value, $arguments);
        }

        $configured = config("model-notification.formatters.{$name}");

        if (is_callable($configured)) {
            return $configured($value, $arguments);
        }

        return match ($name) {
            'currency' => $this->currency($value, $arguments),
            'number' => $this->number($value, $arguments),
            'date' => $this->date($value, $argumentString),
            'truncate' => $this->truncate($value, $argumentString),
            default => throw new InvalidArgumentException("Unknown formatter '{$name}'"),
        };
    }

    protected function currency(mixed $value, array $arguments): string
    {
        $config = config('model-notification.formatters.currency', []);

        $symbol = $arguments[0] ?? $config['symbol'] ?? '$';
        $decimals = array_key_exists(1, $arguments)
            ? (int) $arguments[1]
            : (int) ($config['decimals'] ?? 2);
        $decimalSeparator = $config['decimal_separator'] ?? '.';
        $thousandsSeparator = $config['thousands_separator'] ?? ',';
        $position = $config['position'] ?? 'before';

        $formatted = number_format(
            $this->numericValue('currency', $value),
            $decimals,
            $decimalSeparator,
            $thousandsSeparator
        );

        return $position === 'after'
            ? $formatted . ' ' . $symbol
            : $symbol . $formatted;
    }

    protected function number(mixed $value, array $arguments): string
    {
        $config = config('model-notification.formatters.number', []);

        $decimals = (int) ($arguments[0] ?? $config['decimals'] ?? 0);
        $thousandsSeparator = $arguments[1] ?? $config['thousands_separator'] ?? ',';
        $decimalSeparator = $arguments[2] ?? $config['decimal_separator'] ?? '.';

        return number_format(
            $this->numericValue('number', $value),
            $decimals,
            $decimalSeparator,
            $thousandsSeparator
        );
    }

    protected function date(mixed $value, string $argumentString): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $config = config('model-notification.formatters.date', []);
        $format = $argumentString !== '' ? $argumentString : ($config['format'] ?? 'Y-m-d H:i:s');

        if ($value instanceof DateTimeInterface) {
            $date = Carbon::instance($value);
        } elseif (is_numeric($value)) {
            $date = Carbon::createFromTimestamp((int) $value);
        } else {
            $date = Carbon::parse((string) $value);
        }

        return $date->format($format);
    }

    protected function truncate(mixed $value, string $argumentString): string
    {
        $config = config('model-notification.formatters.truncate', []);

        $length = (int) ($config['length'] ?? 100);
        $suffix = $config['suffix'] ?? '...';

        if ($argumentString !== '') {
            $parts = explode(':', $argumentString, 2);
            $length = (int) trim($parts[0]);

            if (array_key_exists(1, $parts)) {
                $suffix = $parts[1];
            }
        }

        return Str::limit((string) $value, max(0, $length), $suffix);
    }

    protected function numericValue(string $formatter, mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (is_string($value) && is_numeric(trim($value))) {
            return (float) $value;
        }

        throw new InvalidArgumentException("Formatter '{$formatter}' expects a numeric value");
    }
}
