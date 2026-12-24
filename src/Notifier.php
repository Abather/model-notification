<?php

namespace Abather\ModelNotification;

use Abather\ModelNotification\Models\NotificationTemplate;
use Abather\ModelNotification\Resolvers\MethodVariableResolver;
use Abather\ModelNotification\Resolvers\RelationshipVariableResolver;
use Abather\ModelNotification\Resolvers\SimpleVariableResolver;
use Abather\ModelNotification\Resolvers\VariableResolver;
use Abather\ModelNotification\Support\Normalizer;
use Abather\ModelNotification\Support\TemplateStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

trait Notifier
{
    public static function makeTemplateMessage(...$arguments): TemplateMessage
    {
        return TemplateMessage::make(...$arguments)
            ->model(self::class)
            ->preventIncludingFile(self::preventIncludingFile());
    }

    public static function getTemplateMessage($key, $lang, $channel, Model|string|null $receiver = null): ?NotificationTemplate
    {
        $lang = Normalizer::string($lang);
        $channel = Normalizer::string($channel);
        $store = app(TemplateStore::class);

        return $store->find(self::class, $key, $lang, $channel, $receiver)
            ?? $store->find(self::class, $key, config('model-notification.fallback_lang'), $channel, $receiver);
    }

    public static function getTemplateMessages()
    {
        return self::notificationTemplates()->get();
    }

    public static function notificationTemplates()
    {
        return NotificationTemplate::forModel(self::class);
    }

    public function getTemplateMessageText($key, $lang, $channel, Model|string|null $receiver = null): string
    {
        $lang = Normalizer::string($lang);
        $channel = Normalizer::string($channel);

        $template = self::getTemplateMessage($key, $lang, $channel, $receiver);

        if (blank($template)) {
            return '';
        }

        return $this->replaceVariables($template->template, $key, $lang, $channel);
    }

    public function getTemplateMessageProb($key, $lang, $channel, $prob = null, Model|string|null $receiver = null): array|string
    {
        $lang = Normalizer::string($lang);
        $channel = Normalizer::string($channel);

        $template = self::getTemplateMessage($key, $lang, $channel, $receiver);

        if (blank($template)) {
            return [];
        }

        if (blank($template->prob)) {
            return [];
        }

        $template_probs = $template->prob;

        if (filled($prob)) {
            if (! array_key_exists($prob, $template_probs)) {
                return '';
            }

            $template_probs = $template_probs[$prob];

            return $this->replaceVariables($template_probs, $key, $lang, $channel);
        }

        $probs = [];

        foreach ($template_probs as $key => $value) {
            $probs[$key] = $this->replaceVariables($value, $key, $lang, $channel);
        }

        return $probs;
    }

    public function getFile($key, $lang, $channel, $file_path = true, Model|string|null $receiver = null): ?string
    {
        $lang = Normalizer::string($lang);
        $channel = Normalizer::string($channel);

        $template = self::getTemplateMessage($key, $lang, $channel, $receiver);

        if (! $template || ! $template->with_file) {
            return null;
        }

        if ($file_path) {
            return $this->getFilePath();
        }

        return $this->getFileObject();
    }

    public function replaceVariables($text, $key, $lang, $channel): string
    {
        $lang = Normalizer::string($lang);
        $channel = Normalizer::string($channel);

        $resolver = new VariableResolver([
            new SimpleVariableResolver,
            new RelationshipVariableResolver,
            new MethodVariableResolver,
        ]);

        return $resolver->resolve($text, $this, $key, $lang, $channel);
    }

    /**
     * Resolve a file variable such as [file_path] to the stored file URL.
     */
    public function resolveFileVariable($variable): string
    {
        if (self::preventIncludingFile()) {
            return (string) config('model-notification.variables.fallback_value', '');
        }

        return $this->getFilePath();
    }

    public function getFilePath(): string
    {
        $path = $this->getFileValue();

        return $path === '' ? '' : Storage::url($path);
    }

    public function getFileObject()
    {
        $path = $this->getFileValue();

        return $path === '' ? null : Storage::get($path);
    }

    /**
     * The stored file path from the configured attribute (config file_name or static $file_name).
     */
    public function getFileValue(): string
    {
        $attribute = $this->getFileName();
        $value = $this->getAttribute($attribute);

        return filled($value) ? (string) $value : '';
    }

    /**
     * The attribute name on the model that stores the file path.
     */
    public function getFileName(): string
    {
        if (isset(static::$file_name)) {
            return static::$file_name;
        }

        return config('model-notification.file_name');
    }

    /**
     * Variables declared on the model via public static $templateVariables.
     * Both a plain list and a ['variable' => 'Label'] map are supported.
     *
     * @return array<int, string>
     */
    public static function getTemplateVariables(): array
    {
        $variables = self::rawTemplateVariables();

        if ($variables === []) {
            return [];
        }

        return array_is_list($variables) ? array_values($variables) : array_keys($variables);
    }

    /**
     * Options keyed by variable name, ready to feed a Filament variable picker.
     *
     * @return array<string, string>
     */
    public static function getTemplateVariableOptions(): array
    {
        $variables = self::rawTemplateVariables();

        if ($variables === []) {
            return [];
        }

        if (array_is_list($variables)) {
            return array_combine($variables, $variables);
        }

        return $variables;
    }

    /**
     * Whether the model declares a $templateVariables whitelist.
     */
    public static function hasDeclaredTemplateVariables(): bool
    {
        return property_exists(static::class, 'templateVariables')
            && is_array(static::$templateVariables);
    }

    /**
     * @return array<int|string, string>
     */
    protected static function rawTemplateVariables(): array
    {
        if (! self::hasDeclaredTemplateVariables()) {
            return [];
        }

        return static::$templateVariables;
    }

    public static function getVariableStarter(): string
    {
        return config('model-notification.variable_starter', '[');
    }

    public static function getVariableEnder(): string
    {
        return config('model-notification.variable_ender', ']');
    }

    public static function getRelationVariableSymbol(): string
    {
        return config('model-notification.relationship_variable_symbol', '->');
    }

    public static function preventIncludingFile(): bool
    {
        if (isset(static::$prevent_including_file)) {
            $prevent = static::$prevent_including_file;
        } else {
            $prevent = config('model-notification.prevent_including_file');
        }

        return $prevent;
    }

    public static function isFileVariable($variable): bool
    {
        if (isset(static::$file_variables)) {
            $file_variables = static::$file_variables;
        } else {
            $file_variables = config('model-notification.file_variables');
        }

        return in_array($variable, $file_variables, true);
    }

    public static function isRelationshipVariable($variable): bool
    {
        if (! Str::contains($variable, self::getRelationVariableSymbol())) {
            return false;
        }

        if (Str::startsWith($variable, self::getRelationVariableSymbol())) {
            return false;
        }

        return ! Str::endsWith($variable, self::getRelationVariableSymbol());
    }
}
