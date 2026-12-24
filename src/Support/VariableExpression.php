<?php

namespace Abather\ModelNotification\Support;

final class VariableExpression
{
    /**
     * Split a variable expression into its base variable and formatter segments.
     *
     * Example: "amount|currency:€:2" => ["amount", ["currency:€:2"]]
     *
     * Pipes inside quoted method arguments or parentheses do not split.
     *
     * @return array{0: string, 1: array<int, string>}
     */
    public static function parse(string $expression): array
    {
        $segments = [''];
        $depth = 0;
        $quote = null;
        $length = strlen($expression);

        for ($i = 0; $i < $length; $i++) {
            $char = $expression[$i];
            $last = count($segments) - 1;

            if ($quote !== null) {
                $segments[$last] .= $char;

                if ($char === $quote && $expression[$i - 1] !== '\\') {
                    $quote = null;
                }

                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;
                $segments[$last] .= $char;
                continue;
            }

            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth = max(0, $depth - 1);
            }

            if ($char === '|' && $depth === 0) {
                $segments[] = '';
                continue;
            }

            $segments[$last] .= $char;
        }

        $base = trim(array_shift($segments));

        return [$base, array_map('trim', $segments)];
    }
}
