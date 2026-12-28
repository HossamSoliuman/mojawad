<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\ContentItem;
use App\Models\Delivery;
use App\Models\FacebookPost;
use App\Models\Tilawa;
use App\Models\VideoClip;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The stage moves every content type shares — approve, send back, record a
 * post, undo it — translated into what each asset's own pipeline expects.
 * Each returns false when the item is not in a state that allows the move.
 */
class ContentActions
{
    public function __construct(private ContentSpine $spine, private FacebookPostPublisher $facebook, private YoutubePublisher $youtube) {}

    /**
     * Start a long video for a recitation: it joins production at the card step.
     */
    public function startLongVideo(Tilawa $tilawa): ContentItem
    {
        if ($tilawa->production_stage === null) {
            $tilawa->update(['production_stage' => 'preparing']);
        }

        return $this->spine->longVideoFor($tilawa);
    }

    public function canApprove(ContentItem $item): bool
    {
        $subject = $item->subject;

        return match (true) {
            $subject instanceof Tilawa => $subject->production_stage === 'preparing'
                && $subject->brand_status === 'ready'
                && filled($subject->brand_card['card_image'] ?? null),
            $subject instanceof VideoClip => $subject->status === 'completed' && $item->approved_at === null,
            $subject instanceof FacebookPost => in_array($subject->status, ['draft', 'ready'], true),
            default => false,
        };
    }

    /**
     * Pass review: the piece is good to go out.
     */
    public function approve(ContentItem $item): bool
    {
        if (! $this->canApprove($item)) {
            return false;
        }

        $subject = $item->subject;

        match (true) {
            $subject instanceof Tilawa => $subject->update(['production_stage' => 'publishing']),
            $subject instanceof VideoClip => $item->forceFill(['approved_at' => now()])->save(),
            $subject instanceof FacebookPost => $subject->update([
                'status' => 'scheduled',
                'scheduled_for' => null,
                'publish_attempted_at' => null,
                'publish_error' => null,
            ]),
        };

        $this->spine->refresh($item->refresh());

        return true;
    }

    public function canSendBack(ContentItem $item): bool
    {
        $subject = $item->subject;
        $posted = $item->deliveries()->get()->contains(fn (Delivery $delivery) => $delivery->isPosted() || $delivery->isBeingSent());

        return match (true) {
            $subject instanceof Tilawa => $subject->production_stage === 'publishing' && ! $posted,
            $subject instanceof VideoClip => $item->approved_at !== null && ! $posted,
            $subject instanceof FacebookPost => $subject->status === 'scheduled' && ! $subject->isLive(),
            default => false,
        };
    }

    /**
     * Undo the approval of a long video and keep its render, so it waits in
     * review again.
     */
    public function backToReview(ContentItem $item): bool
    {
        $subject = $item->subject;

        if (! $subject instanceof Tilawa || ! $this->canSendBack($item) || blank($subject->brand_video_path)) {
            return false;
        }

        $subject->update(['production_stage' => 'preparing', 'brand_status' => 'ready', 'brand_error' => null]);

        $item->deliveries()->whereNot('status', 'completed')->get()->each->delete();
        $item->update(['slot_at' => null]);
        $this->spine->refresh($item->refresh());

        return true;
    }

    /**
     * Undo an approval: a long video goes back to its card (its render is
     * dropped), a short back to review, a post back to review with its slot freed.
     */
    public function sendBack(ContentItem $item): bool
    {
        if (! $this->canSendBack($item)) {
            return false;
        }

        $subject = $item->subject;

        match (true) {
            $subject instanceof Tilawa => $subject->update([
                'production_stage' => 'preparing',
                'brand_video_path' => null,
                'brand_status' => 'none',
                'brand_error' => null,
            ]),
            $subject instanceof VideoClip => $item->forceFill(['approved_at' => null])->save(),
            $subject instanceof FacebookPost => $subject->update([
                'status' => 'ready',
                'scheduled_for' => null,
                'publish_attempted_at' => null,
                'publish_error' => null,
            ]),
        };

        $item->deliveries()->whereNot('status', 'completed')->get()->each->delete();
        $item->update(['slot_at' => null]);
        $this->spine->refresh($item->refresh());

        return true;
    }

    /**
     * Give an approved piece a time of its own, or null to plan it again. The
     * others are planned around it.
     */
    public function chooseSlot(ContentItem $item, ?CarbonInterface $at): bool
    {
        if ($item->stage !== 'ready' || $item->deliveries()->get()->contains(fn (Delivery $delivery) => $delivery->isBeingSent())) {
            return false;
        }

        return $item->update(['slot_at' => $at?->copy()->utc()]);
    }

    /**
     * Ask for a short or a long video to be uploaded to a channel and go live
     * at once. The auto poster picks the request up within a minute, also
     * while auto posting is off.
     */
    public function postNow(ContentItem $item, string $channel, ?int $userId): bool
    {
        if ($item->subject instanceof FacebookPost || ! $this->canRecordPost($item, $channel)) {
            return false;
        }

        $delivery = Delivery::firstOrNew(['content_item_id' => $item->id, 'channel' => $channel]);

        if ($delivery->exists && ! $delivery->isStopped()) {
            return false;
        }

        return $delivery->fill([
            'status' => 'pending',
            'scheduled_at' => now(),
            'error' => null,
            'meta' => ['post_now' => true] + ($delivery->meta ?? []),
            'created_by' => $userId,
        ])->save();
    }

    /**
     * Whether the piece can be recorded as posted on a channel. A post that
     * went out on Facebook through the page API is already recorded.
     */
    public function canRecordPost(ContentItem $item, string $channel): bool
    {
        if ($item->subject instanceof FacebookPost && $channel === 'facebook' && $item->subject->isLive()) {
            return false;
        }

        if (! Channel::targetsFor($item->type)->contains('key', $channel)) {
            return false;
        }

        $subject = $item->subject;

        return match (true) {
            $subject instanceof Tilawa => in_array($subject->production_stage, ['publishing', 'published'], true)
                && $subject->brand_status === 'ready',
            default => $item->approved_at !== null,
        };
    }

    /**
     * Record that the piece was posted to a channel by hand. A go-live time
     * still ahead means it was scheduled on the platform for then.
     */
    public function markPosted(ContentItem $item, string $channel, ?string $url, ?CarbonInterface $goesLiveAt, ?int $userId): bool
    {
        if (! $this->canRecordPost($item, $channel)) {
            return false;
        }

        $subject = $item->subject;

        if ($subject instanceof FacebookPost && $channel === 'facebook') {
            $subject->update([
                'status' => 'published',
                'published_at' => $goesLiveAt?->copy()->utc() ?? now(),
                'external_url' => filled($url) ? trim($url) : null,
                'publish_error' => null,
            ]);

            return true;
        }

        Delivery::updateOrCreate(
            ['content_item_id' => $item->id, 'channel' => $channel],
            [
                'status' => 'completed',
                'external_url' => filled($url) ? trim($url) : null,
                'published_at' => $goesLiveAt?->copy()->utc() ?? now(),
                'error' => null,
                'created_by' => $userId,
            ],
        );

        $this->advanceLongVideo($item);

        return true;
    }

    /**
     * Book a piece into a channel slot without posting it yet.
     */
    public function book(ContentItem $item, string $channel, CarbonInterface $at, ?int $userId): bool
    {
        if (! $this->canRecordPost($item, $channel)) {
            return false;
        }

        $delivery = Delivery::firstOrNew(['content_item_id' => $item->id, 'channel' => $channel]);

        if ($delivery->isPosted()) {
            return false;
        }

        $delivery->fill(['status' => 'pending', 'scheduled_at' => $at->copy()->utc(), 'created_by' => $userId])->save();

        return true;
    }

    public function saveLink(ContentItem $item, string $channel, string $url): bool
    {
        $subject = $item->subject;

        if ($subject instanceof FacebookPost && $channel === 'facebook') {
            return in_array($subject->status, ['published', 'archived'], true)
                && $subject->update(['external_url' => trim($url)]);
        }

        return $item->deliveries()
            ->where('channel', $channel)
            ->where('status', 'completed')
            ->update(['external_url' => trim($url)]) > 0;
    }

    public function unmarkPosted(ContentItem $item, string $channel): bool
    {
        $post = $item->subject;

        if ($post instanceof FacebookPost && $channel === 'facebook') {
            if ($post->isLive() || ! in_array($post->status, ['published', 'archived'], true)) {
                return false;
            }

            return $post->update(['status' => 'scheduled', 'published_at' => null, 'external_url' => null]);
        }

        $delivery = $item->deliveries()->where('channel', $channel)->first();

        if ($delivery === null || $delivery->isSentByApp()) {
            return false;
        }

        $delivery->delete();
        $this->dropPassedSlot($item);

        $subject = $item->subject;

        if ($subject instanceof Tilawa && $subject->production_stage === 'published') {
            $subject->update(['production_stage' => 'publishing']);
        }

        return true;
    }

    /**
     * Take a piece the app posted off a channel. It waits in review
     * again, so auto posting does not send it back. One that is also out on
     * another channel keeps its stage, and a removed delivery holds it back.
     */
    public function deleteFromChannel(ContentItem $item, string $channel): bool
    {
        $delivery = $item->deliveries()->where('channel', $channel)->first();

        if ($delivery === null || ! $delivery->isDeletable()) {
            return false;
        }

        match ($channel) {
            'facebook' => $this->facebook->deletePost($delivery->external_id),
            'youtube' => $this->youtube->delete($delivery->external_id),
        };

        DB::transaction(function () use ($item, $delivery): void {
            $subject = $item->subject;

            if ($subject instanceof FacebookPost) {
                $subject->update([
                    'status' => 'ready',
                    'scheduled_for' => null,
                    'published_at' => null,
                    'external_id' => null,
                    'external_url' => null,
                    'publish_attempted_at' => null,
                    'publish_error' => null,
                ]);
                $item->refresh()->update(['slot_at' => null]);

                return;
            }

            $delivery->update([
                'status' => 'removed',
                'external_id' => null,
                'external_url' => null,
                'published_at' => null,
                'scheduled_at' => null,
                'error' => null,
            ]);
            $item->refresh()->update(['slot_at' => null]);

            if ($item->deliveries()->posted()->exists()) {
                return;
            }

            if (! $subject instanceof Tilawa) {
                $this->sendBack($item);

                return;
            }

            if ($subject->production_stage === 'published') {
                $subject->update(['production_stage' => 'publishing']);
            }

            $this->backToReview($item->refresh());
        });

        return true;
    }

    /**
     * Clear a failed upload, so the piece is planned into a slot again. One
     * that has been out elsewhere for too long to be followed goes out at once.
     */
    public function retryDelivery(ContentItem $item, string $channel, ?int $userId): bool
    {
        $failed = $item->deliveries()->where('channel', $channel)->where('status', 'failed')->first();

        if ($failed === null) {
            return false;
        }

        if ($item->deliveries()->posted()->where('published_at', '<', now()->subHours(AutoPoster::FOLLOW_HOURS))->exists()) {
            return $this->postNow($item, $channel, $userId);
        }

        $this->dropPassedSlot($item);

        return (bool) $failed->delete();
    }

    /**
     * A chosen time that has passed would send the piece at once, so it goes
     * back to the plan instead.
     */
    private function dropPassedSlot(ContentItem $item): void
    {
        if ($item->slot_at?->isPast()) {
            $item->update(['slot_at' => null]);
        }
    }

    /**
     * Throw away a short or a post that did not pass review.
     */
    public function discard(ContentItem $item): bool
    {
        $subject = $item->subject;

        if ($item->deliveries()->posted()->exists()) {
            return false;
        }

        if ($subject instanceof VideoClip) {
            $subject->deleteFiles();
            $subject->delete();

            return true;
        }

        if ($subject instanceof FacebookPost && ! $subject->isLive() && in_array($subject->status, ['draft', 'ready', 'scheduled'], true)) {
            $subject->deleteOwnImage();
            $subject->delete();

            return true;
        }

        return false;
    }

    /**
     * A long video posted on every manual channel it targets has gone out.
     */
    private function advanceLongVideo(ContentItem $item): void
    {
        $subject = $item->subject;

        if (! $subject instanceof Tilawa || $subject->production_stage !== 'publishing') {
            return;
        }

        $targets = Channel::targetsFor('long_video')->reject->isAuto()->pluck('key');
        $posted = $item->deliveries()->posted()->whereIn('channel', $targets)->count();

        if ($targets->isNotEmpty() && $posted >= $targets->count()) {
            $subject->update(['production_stage' => 'published']);
        }
    }
}
