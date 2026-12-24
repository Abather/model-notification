<?php

namespace Abather\ModelNotification\DTOs;

use Abather\ModelNotification\Support\Normalizer;

class TemplateDTO
{
    public function __construct(
        public readonly ?int $id,
        public readonly string $model,
        public readonly string $key,
        public readonly string $lang,
        public readonly string $channel,
        public readonly string $template,
        public readonly bool $withFile,
        public readonly ?array $prob,
        public readonly string $receiver = '',
    ) {}

    /**
     * Create a DTO for a new template.
     */
    public static function create(array $data): self
    {
        return new self(
            id: null,
            model: $data['model'],
            key: $data['key'],
            lang: Normalizer::string($data['lang']),
            channel: Normalizer::string($data['channel']),
            template: $data['template'],
            withFile: $data['with_file'] ?? false,
            prob: $data['prob'] ?? null,
            receiver: Normalizer::receiver($data['receiver'] ?? null),
        );
    }

    /**
     * Create a DTO for updating an existing template.
     */
    public static function update(int $id, array $data): self
    {
        return new self(
            id: $id,
            model: $data['model'] ?? '',
            key: $data['key'] ?? '',
            lang: Normalizer::string($data['lang'] ?? ''),
            channel: Normalizer::string($data['channel'] ?? ''),
            template: $data['template'] ?? '',
            withFile: $data['with_file'] ?? false,
            prob: $data['prob'] ?? null,
            // Left empty when not given, so a partial update keeps the stored receiver.
            receiver: filled($data['receiver'] ?? null) ? Normalizer::receiver($data['receiver']) : '',
        );
    }

    /**
     * Get only the fillable attributes.
     */
    public function toFillableArray(): array
    {
        return array_filter([
            'model' => $this->model ?: null,
            'receiver' => $this->receiver ?: null,
            'key' => $this->key ?: null,
            'lang' => $this->lang ?: null,
            'channel' => $this->channel ?: null,
            'template' => $this->template ?: null,
            'with_file' => $this->withFile,
            'prob' => $this->prob,
        ], fn ($value) => $value !== null);
    }
}
