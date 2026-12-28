<?php

namespace App\Models;

use App\Observers\DeliveryObserver;
use Carbon\CarbonInterface;
use Database\Factories\DeliveryFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

/**
 * One content item going out to one channel: its schedule, its live link and
 * whether it was posted. A completed delivery whose `published_at` is still
 * ahead was scheduled on the platform and goes live then.
 */
#[ObservedBy(DeliveryObserver::class)]
class Delivery extends Model
{
    /** @use HasFactory<DeliveryFactory> */
    use HasFactory;

    /** Statuses that keep a piece from going out by itself until someone decides. */
    public const STOPPED = ['failed', 'removed'];

    /** Channels the app can delete its own uploads from. */
    private const DELETABLE_FROM = ['facebook', 'youtube'];

    protected $fillable = [
        'content_item_id',
        'channel',
        'status',
        'external_id',
        'external_url',
        'error',
        'meta',
        'scheduled_at',
        'published_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function contentItem(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class);
    }

    /**
     * The recitation the delivered piece was made from.
     */
    public function tilawa(): HasOneThrough
    {
        return $this->hasOneThrough(Tilawa::class, ContentItem::class, 'id', 'id', 'content_item_id', 'tilawa_id');
    }

    public function channelModel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel', 'key');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeProcessing(Builder $query): Builder
    {
        return $query->whereIn('status', ['pending', 'processing']);
    }

    public function scopePosted(Builder $query): Builder
    {
        return $query->where('status', 'completed');
    }

    public function isPosted(): bool
    {
        return $this->status === 'completed';
    }

    /**
     * Uploaded by the app itself, now or right at this moment, so it cannot be
     * undone here: the platform holds it.
     */
    public function isSentByApp(): bool
    {
        return $this->isBeingSent() || filled($this->external_id);
    }

    /**
     * Posted on the channel by the app, now or held there for later, so the
     * app can delete it there too.
     */
    public function isDeletable(): bool
    {
        return in_array($this->channel, self::DELETABLE_FROM, true) && $this->isPosted() && filled($this->external_id);
    }

    /**
     * Nothing on the channel, and nothing on its way there by itself: the
     * upload failed, or the post was deleted on purpose.
     */
    public function isStopped(): bool
    {
        return in_array($this->status, self::STOPPED, true);
    }

    /**
     * Uploading, or asked to be posted at once and about to.
     */
    public function isBeingSent(): bool
    {
        return $this->status === 'processing' || $this->isPostNowRequest();
    }

    public function isPostNowRequest(): bool
    {
        return $this->status === 'pending' && ($this->meta['post_now'] ?? false) === true;
    }

    /**
     * Posted and already public, as opposed to scheduled on the platform for later.
     */
    public function isLive(): bool
    {
        return $this->isPosted() && ($this->published_at === null || ! $this->published_at->isFuture());
    }

    /**
     * When the delivery goes (or went) out: its go-live time once posted,
     * otherwise the slot it is booked into.
     */
    public function goesOutAt(): ?CarbonInterface
    {
        return $this->isPosted() ? $this->published_at : $this->scheduled_at;
    }
}
