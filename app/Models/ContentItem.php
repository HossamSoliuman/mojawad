<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ContentItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One piece of content branching from a recitation: a long video, a short or a
 * text post. The asset itself (Tilawa card video, VideoClip, FacebookPost) is
 * the subject; the item carries the stage every type shares and its deliveries
 * to the channels.
 */
class ContentItem extends Model
{
    /** @use HasFactory<ContentItemFactory> */
    use HasFactory;

    public const TYPES = ['long_video', 'short', 'post'];

    /** Hours a chosen slot still counts after it passed with nothing sent. */
    private const CHOSEN_SLOT_GRACE_HOURS = 24;

    /**
     * Stages in the order a piece moves through them. Failed sits beside Make.
     */
    public const STAGES = ['make', 'review', 'ready', 'scheduled', 'live', 'failed'];

    /** @var array<string, string> */
    public const TYPE_ICONS = [
        'long_video' => 'fa-solid fa-film',
        'short' => 'fa-solid fa-mobile-screen',
        'post' => 'fa-solid fa-pen-nib',
    ];

    /** @var array<string, string> */
    public const STAGE_ICONS = [
        'make' => 'fa-solid fa-wand-magic-sparkles',
        'review' => 'fa-solid fa-eye',
        'ready' => 'fa-solid fa-circle-check',
        'scheduled' => 'fa-solid fa-calendar-check',
        'live' => 'fa-solid fa-tower-broadcast',
        'failed' => 'fa-solid fa-triangle-exclamation',
    ];

    /**
     * The stages a type passes through. Every type now shares the same line.
     *
     * @return list<string>
     */
    public static function stagesFor(?string $type): array
    {
        return self::STAGES;
    }

    protected $fillable = [
        'type',
        'stage',
        'subject_type',
        'subject_id',
        'tilawa_id',
        'qari_id',
        'title',
        'approved_at',
        'slot_at',
        'stage_changed_at',
    ];

    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'slot_at' => 'datetime',
            'stage_changed_at' => 'datetime',
        ];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function tilawa(): BelongsTo
    {
        return $this->belongsTo(Tilawa::class);
    }

    public function qari(): BelongsTo
    {
        return $this->belongsTo(Qari::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    public function scopeInStage(Builder $query, string $stage): Builder
    {
        return $query->where('stage', $stage);
    }

    /**
     * Pieces whose slot was chosen by hand and still counts.
     */
    public function scopeWithChosenSlot(Builder $query): Builder
    {
        return $query->where('slot_at', '>=', now()->subHours(self::CHOSEN_SLOT_GRACE_HOURS));
    }

    /**
     * Pieces that still need a slot: nothing failed or was deleted, or a
     * channel that sends by itself has not had its turn yet.
     *
     * @param  list<string>  $autoChannels
     */
    public function scopeStillToSend(Builder $query, array $autoChannels): Builder
    {
        return $query->where(function (Builder $query) use ($autoChannels): void {
            $query->whereDoesntHave('deliveries', fn (Builder $q) => $q->whereIn('status', Delivery::STOPPED));

            foreach ($autoChannels as $channel) {
                $query->orWhereDoesntHave('deliveries', fn (Builder $q) => $q->where('channel', $channel));
            }
        });
    }

    /**
     * The slot chosen by hand instead of the planned one, if it still counts.
     */
    public function chosenSlot(): ?CarbonImmutable
    {
        return $this->slot_at !== null && $this->slot_at->gte(now()->subHours(self::CHOSEN_SLOT_GRACE_HOURS))
            ? CarbonImmutable::instance($this->slot_at)
            : null;
    }

    public function typeLabel(): string
    {
        return self::typeName($this->type);
    }

    public function stageLabel(): string
    {
        return self::stageName($this->stage);
    }

    public static function typeName(string $type): string
    {
        return match ($type) {
            'long_video' => __('Long video'),
            'short' => __('Short'),
            'post' => __('Post'),
            default => $type,
        };
    }

    public static function stageName(string $stage): string
    {
        return match ($stage) {
            'make' => __('Make'),
            'review' => __('Review'),
            'ready' => __('Ready'),
            'scheduled' => __('Scheduled'),
            'live' => __('Published'),
            'failed' => __('Failed'),
            default => $stage,
        };
    }

    /**
     * The delivery to a channel, if one exists (uses the loaded relation).
     */
    public function deliveryTo(string $channel): ?Delivery
    {
        return $this->deliveries->firstWhere('channel', $channel);
    }

    /**
     * Whether an upload of the piece is running or about to. Uses the loaded
     * deliveries.
     */
    public function isBeingSent(): bool
    {
        return $this->deliveries->contains(fn (Delivery $delivery) => $delivery->isBeingSent());
    }

    /**
     * How the piece stands on a channel: live, scheduled (booked or posted
     * ahead), failed or idle (nothing yet). Uses the loaded deliveries.
     */
    public function channelState(string $channel): string
    {
        $delivery = $this->deliveryTo($channel);

        return match (true) {
            $delivery === null => 'idle',
            $delivery->status === 'failed' => 'failed',
            $delivery->isLive() => 'live',
            $delivery->isPosted() || $delivery->scheduled_at !== null => 'scheduled',
            default => 'idle',
        };
    }

    /**
     * The piece opened on its type's board.
     */
    public function boardUrl(): string
    {
        return route(self::boardRoute($this->type), ['stage' => $this->stage, 'item' => $this->id]);
    }

    public static function boardRoute(string $type): string
    {
        return match ($type) {
            'long_video' => 'admin.make.long-videos',
            'post' => 'admin.make.posts',
            default => 'admin.make.shorts',
        };
    }

    /**
     * Where the piece itself is edited: the long videos page with its panel
     * open, the clip editor or the post writer.
     */
    public function editorUrl(): string
    {
        return match ($this->type) {
            'long_video' => route('admin.make.long-videos', ['item' => $this->id]),
            'post' => route('admin.make.posts', ['item' => $this->id]),
            default => route('admin.make.shorts', ['item' => $this->id]),
        };
    }

    /**
     * A still image that represents the piece on boards and in the tree.
     */
    public function thumbnailUrl(): ?string
    {
        $subject = $this->subject;

        return match (true) {
            $subject instanceof Tilawa => $subject->brand_card_image_url
                ?? $subject->brand_cover_url
                ?? ($subject->cover_image ? $subject->cover_url : $this->qari?->image_url),
            $subject instanceof VideoClip => $subject->poster_url,
            $subject instanceof FacebookPost => $subject->hasImage() ? route('admin.social.poster', $subject).'?v='.$subject->imageVersion() : null,
            default => null,
        };
    }
}
