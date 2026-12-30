<?php

namespace App\Services;

use App\Models\ContentItem;
use App\Models\Delivery;
use App\Models\FacebookPost;
use App\Models\Tilawa;
use App\Models\VideoClip;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Keeps one content item per long video, short and text post, and works out
 * the stage each one is in from its asset and its deliveries. The assets keep
 * running their own pipelines (card render, clip render, Facebook scheduler);
 * the spine follows them so every type can share the same boards.
 */
class ContentSpine
{
    public function __construct(private ShortTexts $shortTexts) {}

    /**
     * Bring the content item of an asset up to date, creating it when the asset
     * has become a piece of content. Returns null when the asset has none.
     */
    public function sync(Model $subject): ?ContentItem
    {
        return match (true) {
            $subject instanceof Tilawa => $this->syncTilawa($subject),
            $subject instanceof VideoClip => $this->syncClip($subject),
            $subject instanceof FacebookPost => $this->syncPost($subject),
            default => null,
        };
    }

    /**
     * Drop the content item of a deleted asset, with its deliveries.
     */
    public function forget(Model $subject): void
    {
        ContentItem::query()
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->delete();
    }

    /**
     * A recitation's long video exists while it is in production, and stays
     * afterwards only if it went out to a channel.
     */
    public function syncTilawa(Tilawa $tilawa): ?ContentItem
    {
        $item = $this->itemFor($tilawa);

        if ($tilawa->production_stage === null) {
            if ($item === null) {
                return null;
            }

            if (! $item->deliveries()->exists()) {
                $item->delete();

                return null;
            }
        }

        $item ??= $this->newItem('long_video', $tilawa);

        $item->fill([
            'tilawa_id' => $tilawa->id,
            'qari_id' => $tilawa->qari_id,
            'title' => $tilawa->title_ar,
        ]);

        if (in_array($tilawa->production_stage, ['publishing', 'published'], true)) {
            $item->approved_at ??= now();
        } elseif ($tilawa->production_stage === 'preparing') {
            $item->approved_at = null;
        }

        return $this->settle($item);
    }

    /**
     * The long-video item of a recitation, created on demand (e.g. to record a
     * post for a recitation that never went through production).
     */
    public function longVideoFor(Tilawa $tilawa): ContentItem
    {
        return $this->syncTilawa($tilawa) ?? $this->settle($this->newItem('long_video', $tilawa)->fill([
            'tilawa_id' => $tilawa->id,
            'qari_id' => $tilawa->qari_id,
            'title' => $tilawa->title_ar,
        ]));
    }

    public function syncClip(VideoClip $clip): ContentItem
    {
        $item = $this->itemFor($clip) ?? $this->newItem('short', $clip);
        $tilawa = $clip->tilawa;

        $item->fill([
            'tilawa_id' => $clip->tilawa_id,
            'qari_id' => $tilawa?->qari_id,
            'title' => $this->shortTexts->name($clip),
        ]);

        return $this->settle($item);
    }

    /**
     * A post records its own Facebook publication (by hand or through the
     * page API), so its Facebook delivery mirrors the post rather than the
     * other way round.
     */
    public function syncPost(FacebookPost $post): ContentItem
    {
        $item = $this->itemFor($post) ?? $this->newItem('post', $post);
        $tilawa = $post->tilawa_id ? $post->tilawa : null;

        $item->fill([
            'title' => $post->title,
            'tilawa_id' => $tilawa?->id,
            'qari_id' => $tilawa?->qari_id,
        ]);
        $item->approved_at = in_array($post->status, ['scheduled', 'published', 'archived'], true)
            ? ($item->approved_at ?? now())
            : null;

        $this->settle($item);
        $this->mirrorFacebookDelivery($item, $post);

        return $this->refresh($item);
    }

    /**
     * Work the stage out again, e.g. after one of its deliveries changed.
     */
    public function refresh(ContentItem $item): ContentItem
    {
        return $this->settle($item);
    }

    /**
     * The stage an item is in, from its asset and its deliveries.
     */
    public function resolveStage(ContentItem $item): string
    {
        $subject = $item->subject;
        $deliveries = $item->exists ? $item->deliveries()->get() : collect();

        return match (true) {
            $subject instanceof Tilawa => $this->longVideoStage($subject, $deliveries),
            $subject instanceof VideoClip => match ($subject->status) {
                'failed' => 'failed',
                'completed' => $item->approved_at === null ? 'review' : $this->postingStage($deliveries),
                default => 'make',
            },
            $subject instanceof FacebookPost => match (true) {
                $subject->status === 'draft' => 'make',
                $subject->status === 'ready' => 'review',
                $subject->status === 'scheduled' && filled($subject->publish_error) => 'failed',
                default => $this->postingStage($deliveries),
            },
            default => $item->stage ?? 'make',
        };
    }

    /**
     * Re-work the stage of every item whose posts were scheduled ahead and
     * have gone live since, so nothing waits in Scheduled after its time.
     */
    public function settleDue(): int
    {
        $due = ContentItem::query()
            ->inStage('scheduled')
            ->whereHas('deliveries', fn ($query) => $query->posted()->where('published_at', '<=', now()))
            ->get();

        $due->each(fn (ContentItem $item) => $this->refresh($item));

        return $due->count();
    }

    /**
     * A long video is live as soon as one channel shows it, scheduled while
     * its posts only go live later, and ready until it is posted anywhere.
     * Channels it still misses are flagged on the item, not given a stage.
     *
     * @param  Collection<int, Delivery>  $deliveries
     */
    private function longVideoStage(Tilawa $tilawa, Collection $deliveries): string
    {
        if ($tilawa->production_stage === 'preparing') {
            return match ($tilawa->brand_status) {
                'failed' => 'failed',
                'ready' => 'review',
                default => 'make',
            };
        }

        return match (true) {
            $deliveries->contains(fn (Delivery $delivery) => $delivery->isLive()) => 'live',
            $deliveries->contains(fn (Delivery $delivery) => $delivery->isPosted()) => 'scheduled',
            default => 'ready',
        };
    }

    /**
     * After approval: live once any channel shows it, scheduled once any is
     * booked or posted ahead, otherwise ready to go out.
     *
     * @param  Collection<int, Delivery>  $deliveries
     */
    private function postingStage(Collection $deliveries): string
    {
        if ($deliveries->contains(fn (Delivery $delivery) => $delivery->isLive())) {
            return 'live';
        }

        $booked = $deliveries->contains(fn (Delivery $delivery) => $delivery->isPosted() || $delivery->scheduled_at !== null);

        return $booked ? 'scheduled' : 'ready';
    }

    private function mirrorFacebookDelivery(ContentItem $item, FacebookPost $post): void
    {
        $delivery = $item->deliveries()->where('channel', 'facebook')->first();
        $posted = in_array($post->status, ['published', 'archived'], true);
        $failed = $post->status === 'scheduled' && filled($post->publish_error);

        if (! $posted && ! $failed) {
            $delivery?->delete();

            return;
        }

        $attributes = [
            'status' => $posted ? 'completed' : 'failed',
            'external_id' => $post->external_id,
            'external_url' => $post->external_url,
            'error' => $posted ? null : $post->publish_error,
            'scheduled_at' => null,
            'published_at' => $posted ? ($post->published_at ?? $post->updated_at) : null,
        ];

        if ($delivery === null) {
            $item->deliveries()->create(['channel' => 'facebook', 'created_by' => $post->created_by] + $attributes);

            return;
        }

        $delivery->update($attributes);
    }

    private function settle(ContentItem $item): ContentItem
    {
        $stage = $this->resolveStage($item);

        if ($item->stage !== $stage || ! $item->exists) {
            $item->stage_changed_at = now();
        }

        $item->stage = $stage;
        $item->save();

        return $item;
    }

    private function itemFor(Model $subject): ?ContentItem
    {
        return ContentItem::query()
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->first();
    }

    private function newItem(string $type, Model $subject): ContentItem
    {
        $item = new ContentItem(['type' => $type]);
        $item->subject()->associate($subject);

        return $item;
    }
}
