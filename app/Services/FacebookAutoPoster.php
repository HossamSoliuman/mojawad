<?php

namespace App\Services;

use App\Jobs\PublishFacebookPost;
use App\Jobs\PublishToFacebook;
use App\Models\Channel;
use App\Models\ContentItem;
use App\Models\Delivery;
use App\Models\FacebookPost;
use App\Support\FacebookSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Sends approved content to the Facebook page by itself. A piece is uploaded
 * shortly before its slot and held by Facebook until then, so it goes live on
 * the minute. Pieces asked to be posted at once go first, also while auto
 * posting is off. Each piece is tried once: a failed upload may still have
 * reached the page, so it waits for a person to try it again.
 */
class FacebookAutoPoster
{
    /** How close to its slot a piece is sent, in minutes: not earlier, not later. */
    private const SEND_WITHIN = 45;

    private const SEND_BEFORE = 15;

    /** Hours after a piece went out elsewhere that Facebook still follows. */
    private const FOLLOW_HOURS = 24;

    /** Minutes after which an upload with no outcome was cut off. */
    private const CUT_OFF_AFTER = 90;

    private const PROBLEM_KEY = 'facebook:page-problem';

    public function __construct(
        private PostDesk $posts,
        private ShortDesk $shorts,
        private LongVideoDesk $longVideos,
        private ContentActions $actions,
        private FacebookPostPublisher $page,
    ) {}

    /**
     * Why Facebook refused the page connection the last time, if it did.
     */
    public static function problem(): ?string
    {
        return Cache::get(self::PROBLEM_KEY);
    }

    /**
     * Ask Facebook whether the page connection works, and remember the answer.
     */
    public function checkConnection(): ?string
    {
        try {
            $problem = $this->page->credentialProblem();
        } catch (ConnectionException) {
            $problem = __('Facebook could not be reached.');
        }

        $problem === null
            ? Cache::forget(self::PROBLEM_KEY)
            : Cache::forever(self::PROBLEM_KEY, $problem);

        return $problem;
    }

    /**
     * @return array{sent: int, failed: int, problem: ?string}
     */
    public function run(): array
    {
        $this->failCutOffUploads();

        $requests = $this->postNowRequests();
        $due = $this->due();
        $report = ['sent' => 0, 'failed' => 0, 'problem' => null];

        if ($requests->isEmpty() && $due->isEmpty()) {
            return $report;
        }

        $report['problem'] = $this->checkConnection();

        if ($report['problem'] !== null) {
            $requests->each(fn (Delivery $request) => $request->update(['status' => 'failed', 'error' => $report['problem'], 'scheduled_at' => null]));

            return $report;
        }

        foreach ($requests as $request) {
            $report[$this->send(new PublishToFacebook($request->id)) ? 'sent' : 'failed']++;
        }

        foreach ($due as ['item' => $item, 'at' => $at]) {
            $job = $this->claim($item, $at);

            if ($job !== null) {
                $report[$this->send($job) ? 'sent' : 'failed']++;
            }
        }

        return $report;
    }

    private function send(PublishFacebookPost|PublishToFacebook $job): bool
    {
        try {
            dispatch_sync($job);
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        return true;
    }

    /**
     * @return Collection<int, Delivery>
     */
    private function postNowRequests(): Collection
    {
        return Delivery::query()
            ->where('channel', 'facebook')
            ->where('status', 'pending')
            ->orderBy('id')
            ->get()
            ->filter(fn (Delivery $delivery) => $delivery->isPostNowRequest())
            ->values()
            ->toBase();
    }

    /**
     * The approved pieces to send now, with when each goes live: the ones
     * whose slot is near, and the ones already out on another channel. A time
     * chosen by hand wins over both.
     *
     * @return Collection<int, array{item: ContentItem, at: CarbonImmutable}>
     */
    public function due(): Collection
    {
        $channel = Channel::query()->active()->where('key', 'facebook')->where('auto_post', true)->first();

        if ($channel === null || ! FacebookPublisher::enabled()) {
            return collect();
        }

        $types = array_values(array_filter(ContentItem::TYPES, fn (string $type) => $channel->accepts($type)));
        $earliest = CarbonImmutable::now()->addMinutes(self::SEND_BEFORE);
        $latest = CarbonImmutable::now()->addMinutes(self::SEND_WITHIN);

        $planned = $this->plannedSlots($types)
            ->filter(fn (CarbonImmutable $at) => $at->betweenIncluded($earliest->startOfMinute(), $latest));
        $chosen = $this->chosenSlots($types);

        $times = $this->outElsewhere($types, $earliest, $latest)
            ->union($planned)
            ->diffKeys($chosen)
            ->union($chosen->filter(fn (CarbonImmutable $at) => $at->isPast() || (FacebookSchedule::canHold($at) && $at->lte($latest))));

        return ContentItem::query()
            ->whereIn('id', $times->keys())
            ->whereDoesntHave('deliveries', fn (Builder $q) => $q->where('channel', 'facebook'))
            ->with(['subject', 'deliveries'])
            ->orderBy('id')
            ->get()
            ->filter(fn (ContentItem $item) => $this->actions->canRecordPost($item, 'facebook'))
            ->map(fn (ContentItem $item) => ['item' => $item, 'at' => $times[$item->id]])
            ->sortBy(fn (array $entry) => $entry['at']->getTimestamp())
            ->values()
            ->toBase();
    }

    /**
     * The times chosen by hand, keyed by content item id. One too close for
     * Facebook to hold is sent when its minute comes.
     *
     * @param  list<string>  $types
     * @return Collection<int, CarbonImmutable>
     */
    private function chosenSlots(array $types): Collection
    {
        return ContentItem::query()
            ->whereIn('type', $types)
            ->whereNotNull('approved_at')
            ->withChosenSlot()
            ->get(['id', 'slot_at'])
            ->mapWithKeys(fn (ContentItem $item) => [$item->id => $item->chosenSlot()])
            ->toBase();
    }

    /**
     * Each approved piece's planned slot, keyed by content item id.
     *
     * @param  list<string>  $types
     * @return Collection<int, CarbonImmutable>
     */
    private function plannedSlots(array $types): Collection
    {
        $slots = collect();

        if (in_array('post', $types, true)) {
            $slots = $slots->union($this->posts->slots());
        }

        if (in_array('short', $types, true)) {
            $slots = $slots->union($this->shorts->slots());
        }

        if (in_array('long_video', $types, true)) {
            $byTilawa = $this->longVideos->slots()->reject(fn (array $entry) => $entry['in_progress'] || $entry['posted']);
            $items = ContentItem::query()->ofType('long_video')->whereIn('tilawa_id', $byTilawa->keys())->pluck('id', 'tilawa_id');
            $slots = $slots->union($items->mapWithKeys(fn (int $itemId, int $tilawaId) => [$itemId => $byTilawa[$tilawaId]['at']]));
        }

        return $slots;
    }

    /**
     * Pieces posted or scheduled by hand on another channel first: Facebook
     * goes out at the same time, or as soon as it can when that has passed.
     * Keyed by content item id.
     *
     * @param  list<string>  $types
     * @return Collection<int, CarbonImmutable>
     */
    private function outElsewhere(array $types, CarbonImmutable $earliest, CarbonImmutable $latest): Collection
    {
        return Delivery::query()
            ->posted()
            ->whereNot('channel', 'facebook')
            ->where('published_at', '>=', now()->subHours(self::FOLLOW_HOURS))
            ->whereHas('contentItem', fn (Builder $q) => $q
                ->whereIn('type', $types)
                ->whereNotNull('approved_at')
                ->whereDoesntHave('deliveries', fn (Builder $q) => $q->posted()->where('published_at', '<', now()->subHours(self::FOLLOW_HOURS))))
            ->get(['content_item_id', 'published_at'])
            ->toBase()
            ->groupBy('content_item_id')
            ->map(fn (Collection $deliveries) => CarbonImmutable::instance($deliveries->min('published_at')))
            ->filter(fn (CarbonImmutable $at) => $at->lte($latest))
            ->map(fn (CarbonImmutable $at) => $at->max($earliest));
    }

    /**
     * Take the piece for this run and return the job that sends it, or null
     * when it was taken in the meantime.
     */
    private function claim(ContentItem $item, CarbonImmutable $at): PublishFacebookPost|PublishToFacebook|null
    {
        $subject = $item->subject;

        if ($subject instanceof FacebookPost) {
            $claimed = FacebookPost::query()
                ->whereKey($subject->id)
                ->where('status', 'scheduled')
                ->whereNull('external_id')
                ->whereNull('publish_attempted_at')
                ->update(['publish_attempted_at' => now()]) === 1;

            return $claimed ? new PublishFacebookPost($subject->id, $at->getTimestamp()) : null;
        }

        $delivery = $item->deliveries()->firstOrCreate(
            ['channel' => 'facebook'],
            ['status' => 'processing', 'scheduled_at' => $at->utc()],
        );

        return $delivery->wasRecentlyCreated ? new PublishToFacebook($delivery->id, $at->getTimestamp()) : null;
    }

    /**
     * An upload interrupted by a restart leaves no outcome behind. Show it as
     * failed, so it does not look sent and does not hold up the ones after it.
     */
    private function failCutOffUploads(): void
    {
        $before = now()->subMinutes(self::CUT_OFF_AFTER);
        $message = __('The upload was cut off. Check the page before trying again.');

        Delivery::query()
            ->where('channel', 'facebook')
            ->where('status', 'processing')
            ->where('updated_at', '<', $before)
            ->get()
            ->each(fn (Delivery $delivery) => $delivery->update(['status' => 'failed', 'error' => $message, 'scheduled_at' => null]));

        FacebookPost::query()
            ->where('status', 'scheduled')
            ->whereNull('external_id')
            ->whereNull('publish_error')
            ->where('publish_attempted_at', '<', $before)
            ->get()
            ->each(fn (FacebookPost $post) => $post->update(['publish_error' => $message]));
    }
}
