<?php

namespace Abather\ModelNotification\Validators;

use Abather\ModelNotification\DTOs\ValidationResult;
use Abather\ModelNotification\Formatters\FormatterManager;
use Abather\ModelNotification\Support\VariableExpression;
use Illuminate\Database\Eloquent\Model;

class TemplateValidator
{
    /**
     * Validate a template.
     */
    public function validate(
        string $template,
        Model|string|null $model = null,
        array $knownVariables = []
    ): ValidationResult {
        $result = ValidationResult::success();

        // Check if validation is enabled
        if (!config('model-notification.validation.enabled', true)) {
            return $result;
        }

        // Check max template length
        $maxLength = config('model-notification.validation.max_template_length', 10000);
        if (strlen($template) > $maxLength) {
            $result->addError("Template exceeds maximum length of {$maxLength} characters");
        }

        // Validate bracket syntax
        $this->validateBrackets($template, $result);

        // Validate variable names and formatters
        $this->validateVariableNames($template, $result);

        // Check variables against the model's declared whitelist
        if ($model !== null) {
            $this->validateDeclaredVariables($template, $result, $model);
        }

        // Check for undefined variables (if strict mode)
        if (config('model-notification.validation.check_undefined_variables', false) && !empty($knownVariables)) {
            $this->checkUndefinedVariables($template, $result, $knownVariables);
        }

        return $result;
    }

    /**
     * Validate bracket syntax.
     */
    protected function validateBrackets(string $template, ValidationResult $result): void
    {
        $starter = (string) config('model-notification.variables.starter', '[');
        $ender = (string) config('model-notification.variables.ender', ']');

        if ($starter === '' || $ender === '') {
            return;
        }

        $starterCount = substr_count($template, $starter);
        $enderCount = substr_count($template, $ender);

        if ($starterCount !== $enderCount) {
            $result->addError("Mismatched brackets: found {$starterCount} opening and {$enderCount} closing brackets");
        }

        // Check for nested brackets
        $depth = 0;
        $maxDepth = 0;
        $pos = 0;
        while (($matchPos = strpos($template, $starter, $pos)) !== false) {
            $depth++;
            $maxDepth = max($maxDepth, $depth);

            // Find matching ender
            $endPos = strpos($template, $ender, $matchPos);
            if ($endPos === false) {
                $result->addError("Unclosed bracket at position {$matchPos}");
                return;
            }

            $depth--;
            $pos = $endPos + 1;
        }

        if ($depth !== 0) {
            $result->addError("Unclosed brackets found (depth: {$depth})");
        }
    }

    /**
     * Validate variable names and attached formatters.
     */
    protected function validateVariableNames(string $template, ValidationResult $result): void
    {
        $relationshipSymbol = config('model-notification.variables.relationship_symbol', '->');
        $methodSymbol = config('model-notification.variables.method_symbol', '()');

        foreach ($this->extractVariables($template) as $variable) {
            // Check for empty variable
            if (trim($variable) === '') {
                $result->addError("Empty variable found");
                continue;
            }

            [$base, $formatters] = VariableExpression::parse($variable);

            if ($base === '') {
                $result->addError("Variable '{$variable}' is missing a variable name");
                continue;
            }

            // Check for invalid characters in the variable name
            if (preg_match('/[^a-zA-Z0-9_\-\->\(\)\s"\',]/', $base)) {
                $result->addError("Variable '{$variable}' contains invalid characters");
            }

            // Check for consecutive relationship symbols
            if (str_contains($base, $relationshipSymbol . $relationshipSymbol)) {
                $result->addError("Variable '{$variable}' has consecutive relationship symbols");
            }

            // Check for method syntax without method name
            if (str_ends_with($base, $methodSymbol) && strlen($base) <= strlen($methodSymbol)) {
                $result->addError("Variable '{$variable}' has empty method name");
            }

            $this->validateFormatters($variable, $formatters, $result);
        }
    }

    /**
     * Validate the formatter segments of a variable expression.
     *
     * @param array<int, string> $formatters
     */
    protected function validateFormatters(string $variable, array $formatters, ValidationResult $result): void
    {
        foreach ($formatters as $segment) {
            if ($segment === '') {
                $result->addError("Empty formatter in variable '{$variable}'");
                continue;
            }

            [$name] = array_pad(explode(':', $segment, 2), 2, '');
            $name = trim($name);

            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
                $result->addError("Formatter '{$name}' in variable '{$variable}' has an invalid name");
                continue;
            }

            if (!FormatterManager::isKnown($name)) {
                $result->addError("Unknown formatter '{$name}' in variable '{$variable}'");
            }
        }
    }

    /**
     * Reject variables that are not declared in the model's $templateVariables list.
     */
    protected function validateDeclaredVariables(string $template, ValidationResult $result, Model|string $model): void
    {
        $class = $model instanceof Model ? get_class($model) : $model;

        if (!class_exists($class) || !method_exists($class, 'hasDeclaredTemplateVariables')) {
            return;
        }

        if (!$class::hasDeclaredTemplateVariables()) {
            return;
        }

        $allowed = $class::getTemplateVariables();

        foreach ($this->extractVariables($template) as $variable) {
            [$base] = VariableExpression::parse($variable);

            if ($base === '') {
                continue;
            }

            if (!in_array($base, $allowed, true)) {
                $result->addError("Variable '{$base}' is not declared in \$templateVariables on {$class}");
            }
        }
    }

    /**
     * Check for undefined variables.
     */
    protected function checkUndefinedVariables(string $template, ValidationResult $result, array $knownVariables): void
    {
        foreach ($this->extractVariables($template) as $variable) {
            [$base] = VariableExpression::parse($variable);

            // Extract variable name (remove method call syntax, relationship syntax)
            $varName = preg_replace('/\(.+\)$/', '', $base); // Remove method calls
            $varName = preg_replace('/->.+$/', '', $varName); // Remove relationship access

            if (!in_array($varName, $knownVariables, true)) {
                $result->addWarning("Variable '{$variable}' may be undefined");
            }
        }
    }

    /**
     * Extract all variables from template.
     */
    protected function extractVariables(string $template): array
    {
        $starter = (string) config('model-notification.variables.starter', '[');
        $ender = (string) config('model-notification.variables.ender', ']');

        $variables = [];
        $pos = 0;

        if ($starter === '' || $ender === '') {
            return [];
        }

        $starterLength = strlen($starter);

        while (($matchPos = strpos($template, $starter, $pos)) !== false) {
            $endPos = strpos($template, $ender, $matchPos + $starterLength);

            if ($endPos === false) {
                break;
            }

            $variable = substr($template, $matchPos + $starterLength, $endPos - $matchPos - $starterLength);
            $variables[] = $variable;

            $pos = $endPos + strlen($ender);
        }

        return $variables;
    }
}
