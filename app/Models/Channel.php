<?php

namespace App\Models;

use App\Services\FacebookPublisher;
use App\Services\YoutubePublisher;
use Database\Factories\ChannelFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place finished content goes out to: the site, a social platform or the
 * podcast feed. `accepts` lists the content types it takes; `mode` says
 * whether posts go out by hand (with a copy kit) or automatically. A manual
 * channel with `auto_post` on also gets its approved content sent to it.
 */
class Channel extends Model
{
    /** @use HasFactory<ChannelFactory> */
    use HasFactory;

    public const MODES = ['manual', 'auto'];

    /** @var array<string, string> */
    public const ICONS = [
        'site' => 'fa-solid fa-globe',
        'youtube' => 'fa-brands fa-youtube',
        'facebook' => 'fa-brands fa-facebook',
        'instagram' => 'fa-brands fa-instagram',
        'tiktok' => 'fa-brands fa-tiktok',
        'podcast' => 'fa-solid fa-podcast',
    ];

    protected $fillable = [
        'key',
        'name',
        'mode',
        'auto_post',
        'is_active',
        'accepts',
        'handle',
        'url',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'auto_post' => 'boolean',
            'is_active' => 'boolean',
            'accepts' => 'array',
        ];
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class, 'channel', 'key');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function accepts(string $type): bool
    {
        return in_array($type, $this->accepts ?? [], true);
    }

    /**
     * The content types that can be switched on for the channel. Long videos
     * never go to Facebook.
     *
     * @return list<string>
     */
    public function possibleTypes(): array
    {
        return match ($this->key) {
            'site' => ['recitation', ...ContentItem::TYPES],
            'facebook' => array_values(array_diff(ContentItem::TYPES, ['long_video'])),
            default => ContentItem::TYPES,
        };
    }

    public function isAuto(): bool
    {
        return $this->mode === 'auto';
    }

    /**
     * Whether the app itself can upload to the channel and delete from it.
     */
    public function isConnected(): bool
    {
        return match ($this->key) {
            'facebook' => FacebookPublisher::enabled(),
            'youtube' => YoutubePublisher::enabled(),
            default => false,
        };
    }

    /**
     * The channel's name in the reader's language.
     */
    public function label(): string
    {
        return __($this->name);
    }

    public static function nameOf(string $key): string
    {
        return static::query()->where('key', $key)->first()?->label() ?? $key;
    }

    public function icon(): string
    {
        return self::ICONS[$this->key] ?? 'fa-solid fa-share-nodes';
    }

    /**
     * Keys of the channels a content type is sent to by itself.
     *
     * @return list<string>
     */
    public static function autoPostKeys(string $type): array
    {
        return static::targetsFor($type)->where('auto_post', true)->pluck('key')->values()->all();
    }

    /**
     * Active channels that take a content type, in display order.
     *
     * @return Collection<int, Channel>
     */
    public static function targetsFor(string $type): Collection
    {
        return static::query()->active()->ordered()->get()
            ->filter(fn (Channel $channel) => $channel->accepts($type))
            ->values();
    }
}
