<?php

namespace Abather\ModelNotification\Models;

use Abather\ModelNotification\Exceptions\DuplicatedTemplateException;
use Abather\ModelNotification\Support\Normalizer;
use Abather\ModelNotification\Support\TemplateStore;
use BackedEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class NotificationTemplate extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'model',
        'receiver',
        'key',
        'lang',
        'channel',
        'template',
        'with_file',
        'prob',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'with_file' => 'boolean',
        'prob' => 'array',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
    ];

    protected static function booted()
    {
        static::saved(fn () => app(TemplateStore::class)->flush());
        static::deleted(fn () => app(TemplateStore::class)->flush());

        static::saving(function (NotificationTemplate $template) {
            // An existing row loaded without its receiver must not be reset to the default.
            if (! $template->exists || $template->isDirty('receiver')) {
                $template->receiver = Normalizer::receiver($template->receiver);
            }

            $identity = ['model', 'key', 'lang', 'channel', 'receiver'];

            // Partially loaded rows can't be compared here; the unique index still protects them.
            if (! $template->isDirty($identity) || array_diff($identity, array_keys($template->getAttributes()))) {
                return;
            }

            if (self::templateExists(
                $template->model,
                $template->key,
                $template->lang,
                $template->channel,
                $template->receiver,
                $template->getKey()
            )) {
                throw new DuplicatedTemplateException(
                    $template->model,
                    $template->key,
                    Normalizer::string($template->lang),
                    Normalizer::string($template->channel),
                    receiver: $template->receiver
                );
            }
        });
    }

    public function scopeForModel(Builder $query, string $model): void
    {
        $query->where('model', $model);
    }

    public function scopeForChannel(Builder $query, string|BackedEnum $channel): void
    {
        $query->where('channel', Normalizer::string($channel));
    }

    public function scopeForLang(Builder $query, string|BackedEnum $lang): void
    {
        $query->where('lang', Normalizer::string($lang));
    }

    public function scopeForKey(Builder $query, string $key): void
    {
        $query->where('key', $key);
    }

    public function scopeForReceiver(Builder $query, Model|string|null $receiver = null): void
    {
        $query->where('receiver', Normalizer::receiver($receiver));
    }

    public static function templateExists(
        string $model,
        string $key,
        string|BackedEnum $lang,
        string|BackedEnum $channel,
        Model|string|null $receiver = null,
        int|string|null $exceptId = null
    ): bool {
        return self::where('model', $model)
            ->where('key', $key)
            ->where('lang', Normalizer::string($lang))
            ->where('channel', Normalizer::string($channel))
            ->where('receiver', Normalizer::receiver($receiver))
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->exists();
    }
}
