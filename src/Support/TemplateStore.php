<?php

namespace Abather\ModelNotification\Support;

use Abather\ModelNotification\Models\NotificationTemplate;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Loads a model's templates once per request or queued job.
 */
class TemplateStore
{
    /** @var array<string, Collection> */
    private array $templates = [];

    public function find(string $model, string $key, string|BackedEnum $lang, string|BackedEnum $channel, Model|string|null $receiver = null): ?NotificationTemplate
    {
        $lang = Normalizer::string($lang);
        $channel = Normalizer::string($channel);

        // Newest first, so the oldest row wins if there are duplicates.
        $this->templates[$model] ??= NotificationTemplate::forModel($model)
            ->orderByDesc('id')
            ->get()
            ->keyBy(fn (NotificationTemplate $template) => $this->index($template->key, $template->lang, $template->channel, $template->receiver));

        $template = $this->templates[$model]->get($this->index($key, $lang, $channel, Normalizer::receiver($receiver)));

        // A copy, so changes made by the caller never leak into the store.
        return $template ? clone $template : null;
    }

    public function flush(): void
    {
        $this->templates = [];
    }

    private function index(string $key, string $lang, string $channel, string $receiver): string
    {
        return json_encode([$key, $lang, $channel, $receiver]);
    }
}
