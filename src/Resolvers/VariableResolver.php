<?php

namespace Abather\ModelNotification\Resolvers;

use Abather\ModelNotification\Exceptions\VariableResolutionException;
use Abather\ModelNotification\Exceptions\CircularDependencyException;
use Abather\ModelNotification\Formatters\FormatterManager;
use Abather\ModelNotification\Support\VariableExpression;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class VariableResolver
{
    /**
     * @var array<VariableResolverInterface>
     */
    protected array $resolvers = [];

    /**
     * @var array<string, mixed>
     */
    protected array $resolutionStack = [];

    /**
     * @var int
     */
    protected int $maxDepth = 10;

    protected FormatterManager $formatters;

    public function __construct(array $resolvers = [], ?FormatterManager $formatters = null)
    {
        $this->resolvers = $resolvers;
        $this->formatters = $formatters ?? new FormatterManager();
        $this->maxDepth = config('model-notification.variables.max_depth', 10);
    }

    /**
     * Resolve all variables in a template.
     */
    public function resolve(string $template, Model $model, string $key, string $lang, string $channel): string
    {
        $this->resolutionStack = [];

        $starter = (string) config('model-notification.variables.starter', '[');
        $ender = (string) config('model-notification.variables.ender', ']');

        if ($starter === '' || $ender === '') {
            return $template;
        }

        $values = [];

        // One pass: resolved values are data and are never scanned for more variables.
        return preg_replace_callback(
            '/' . preg_quote($starter, '/') . '(.*?)' . preg_quote($ender, '/') . '/s',
            function (array $match) use (&$values, $model, $key, $lang, $channel) {
                return $values[$match[1]] ??= $this->resolveVariable($match[1], $model, $key, $lang, $channel);
            },
            $template
        );
    }

    /**
     * Resolve a single variable expression (base variable plus optional formatters).
     */
    protected function resolveVariable(string $variable, Model $model, string $key, string $lang, string $channel): string
    {
        // Check for circular dependency
        if (in_array($variable, $this->resolutionStack, true)) {
            throw new CircularDependencyException($variable, $this->resolutionStack);
        }

        // Check max depth
        if (count($this->resolutionStack) >= $this->maxDepth) {
            throw new VariableResolutionException(
                $variable,
                "Maximum resolution depth of {$this->maxDepth} exceeded"
            );
        }

        [$base] = VariableExpression::parse($variable);

        // Add to resolution stack
        $this->resolutionStack[] = $variable;

        try {
            $value = $this->resolveBase($base, $variable, $model, $key, $lang, $channel);
            $value = $this->formatValue($variable, $value);

            // Remove from resolution stack
            array_pop($this->resolutionStack);

            return (string) $value;
        } catch (VariableResolutionException $e) {
            array_pop($this->resolutionStack);
            throw $e;
        }
    }

    /**
     * Resolve the base variable value from the model.
     */
    protected function resolveBase(string $base, string $variable, Model $model, string $key, string $lang, string $channel): string|int|float|bool|null
    {
        // Declared variables restrict what a model can expose.
        if ($this->hasDeclaredVariables($model) && !in_array($base, $model::getTemplateVariables(), true)) {
            return $this->unresolved($variable, "Variable '{$base}' is not declared on " . get_class($model));
        }

        // File variables resolve to the model's file URL.
        if (method_exists($model, 'isFileVariable') && $model->isFileVariable($base) && method_exists($model, 'resolveFileVariable')) {
            return $model->resolveFileVariable($base);
        }

        // Try each resolver in order
        foreach ($this->resolvers as $resolver) {
            if ($resolver->canResolve($base)) {
                return $resolver->resolve($base, $model, $key, $lang, $channel);
            }
        }

        return $this->unresolved($variable, "No resolver found for variable");
    }

    /**
     * Apply formatters attached to the variable expression.
     */
    protected function formatValue(string $variable, mixed $value): mixed
    {
        try {
            return $this->formatters->apply($variable, $value);
        } catch (\Throwable $e) {
            return $this->unresolved($variable, $e->getMessage());
        }
    }

    /**
     * Return the fallback value, or throw in strict mode.
     */
    protected function unresolved(string $variable, string $reason): string
    {
        if (config('model-notification.variables.strict_mode', false)) {
            throw new VariableResolutionException($variable, $reason);
        }

        $fallback = (string) config('model-notification.variables.fallback_value', '');

        Log::debug('Variable could not be resolved, using fallback', [
            'variable' => $variable,
            'reason' => $reason,
            'fallback' => $fallback,
        ]);

        return $fallback;
    }

    /**
     * Check whether the model declares an explicit variable whitelist.
     */
    protected function hasDeclaredVariables(Model $model): bool
    {
        return method_exists($model, 'hasDeclaredTemplateVariables') && $model::hasDeclaredTemplateVariables();
    }

    /**
     * Add a resolver to the chain.
     */
    public function addResolver(VariableResolverInterface $resolver): self
    {
        $this->resolvers[] = $resolver;
        return $this;
    }

    /**
     * Get all resolvers.
     */
    public function getResolvers(): array
    {
        return $this->resolvers;
    }

    /**
     * Get the formatter manager.
     */
    public function getFormatterManager(): FormatterManager
    {
        return $this->formatters;
    }

    /**
     * Register a custom formatter on the resolver.
     */
    public function registerFormatter(string $name, callable $formatter): self
    {
        $this->formatters->register($name, $formatter);

        return $this;
    }
}
