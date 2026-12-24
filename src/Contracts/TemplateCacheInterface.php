<?php

namespace Abather\ModelNotification\Contracts;

use Abather\ModelNotification\DTOs\TemplateDTO;
use Abather\ModelNotification\Models\NotificationTemplate;
use BackedEnum;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

interface TemplateCacheInterface
{
    /**
     * Find a template by key, language, channel, and model.
     *
     * @param  string  $lang
     * @param  string  $channel
     * @param  Model|string|null  $receiver  Defaults to the configured receiver.
     */
    public function findByKey(string $key, string|BackedEnum $lang, string|BackedEnum $channel, string $model, Model|string|null $receiver = null): ?NotificationTemplate;

    /**
     * Find all templates for a specific model.
     *
     * @return Collection<int, NotificationTemplate>
     */
    public function findForModel(string $model): Collection;

    /**
     * Save a new template.
     */
    public function save(TemplateDTO $dto): NotificationTemplate;

    /**
     * Update an existing template.
     */
    public function update(int $id, TemplateDTO $dto): NotificationTemplate;

    /**
     * Delete a template by ID.
     */
    public function delete(int $id): bool;

    /**
     * Check if a template exists.
     *
     * @param  string  $lang
     * @param  string  $channel
     * @param  Model|string|null  $receiver  Defaults to the configured receiver.
     */
    public function exists(string $model, string $key, string|BackedEnum $lang, string|BackedEnum $channel, Model|string|null $receiver = null): bool;

    /**
     * Clear cache for a specific model.
     */
    public function clearModelCache(string $model): void;

    /**
     * Clear cache for a specific template key.
     */
    public function clearTemplateCache(string $key): void;
}
