<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\ContentItem;
use App\Models\Delivery;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Sends approved content to a channel by itself. A piece is uploaded shortly
 * before its slot and held by the platform until then, so it goes live on the
 * minute. Pieces asked to be posted at once go first, also while auto posting
 * is off. Each piece is tried once: a failed upload may still have reached the
 * channel, so it waits for a person to try it again.
 */
abstract class AutoPoster
{
    /** How close to its slot a piece is sent, in minutes: not earlier, not later. */
    private const SEND_WITHIN = 45;

    private const SEND_BEFORE = 15;

    /** Hours after a piece went out elsewhere that the channel still follows. */
    public const FOLLOW_HOURS = 24;

    /** Minutes after which an upload with no outcome was cut off. */
    private const CUT_OFF_AFTER = 90;

    public function __construct(
        private PostDesk $posts,
        private ShortDesk $shorts,
        private LongVideoDesk $longVideos,
        private ContentActions $actions,
    ) {}

    /**
     * The key of the channel pieces are sent to.
     */
    abstract public function channel(): string;

    abstract public function isConnected(): bool;

    /**
     * Why the platform refuses the connection, if it does.
     */
    abstract protected function credentialProblem(): ?string;

    /**
     * Whether the platform can be handed a piece now to show at that time.
     */
    abstract protected function canHold(CarbonImmutable $at): bool;

    /**
     * The job that uploads the piece, to go live at once when no time is given.
     */
    abstract protected function jobFor(Delivery $delivery, ?CarbonImmutable $at): ShouldQueue;

    /**
     * The content types the app can upload to the channel.
     *
     * @return list<string>
     */
    protected function types(): array
    {
        return ContentItem::TYPES;
    }

    public function channelName(): string
    {
        return Channel::nameOf($this->channel());
    }

    /**
     * Why the platform refused the connection the last time, if it did.
     */
    public function problem(): ?string
    {
        return Cache::get($this->problemKey());
    }

    /**
     * Ask the platform whether the connection works, and remember the answer.
     */
    public function checkConnection(): ?string
    {
        try {
            $problem = $this->credentialProblem();
        } catch (ConnectionException) {
            $problem = __(':channel could not be reached.', ['channel' => $this->channelName()]);
        }

        $problem === null
            ? Cache::forget($this->problemKey())
            : Cache::forever($this->problemKey(), $problem);

        return $problem;
    }

    /**
     * Take the pieces to send in this run: the ones asked to be posted at once
     * and the due ones. With the connection down nothing is taken.
     *
     * @param  Collection<int, array{item: ContentItem, at: CarbonImmutable}>  $due
     * @return array{jobs: Collection<int, ShouldQueue>, problem: ?string}
     */
    public function take(Collection $due): array
    {
        $requests = $this->postNowRequests();

        if ($requests->isEmpty() && $due->isEmpty()) {
            return ['jobs' => collect(), 'problem' => null];
        }

        $problem = $this->checkConnection();

        if ($problem !== null) {
            $requests->each(fn (Delivery $request) => $request->update(['status' => 'failed', 'error' => $problem, 'scheduled_at' => null]));

            return ['jobs' => collect(), 'problem' => $problem];
        }

        $jobs = $requests
            ->map(fn (Delivery $request) => $this->jobFor($request, null))
            ->concat($due->map(fn (array $entry) => $this->claim($entry['item'], $entry['at']))->filter())
            ->values();

        return ['jobs' => $jobs, 'problem' => null];
    }

    public function send(ShouldQueue $job): bool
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
            ->where('channel', $this->channel())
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
        $channel = Channel::query()->active()->where('key', $this->channel())->where('auto_post', true)->first();

        if ($channel === null || ! $this->isConnected()) {
            return collect();
        }

        $types = array_values(array_filter($this->types(), fn (string $type) => $channel->accepts($type)));
        $earliest = CarbonImmutable::now()->addMinutes(self::SEND_BEFORE);
        $latest = CarbonImmutable::now()->addMinutes(self::SEND_WITHIN);

        $planned = $this->plannedSlots($types)
            ->filter(fn (CarbonImmutable $at) => $at->betweenIncluded($earliest->startOfMinute(), $latest));
        $chosen = $this->chosenSlots($types);

        $times = $this->outElsewhere($types, $earliest, $latest)
            ->union($planned)
            ->diffKeys($chosen)
            ->union($chosen->filter(fn (CarbonImmutable $at) => $at->isPast() || ($this->canHold($at) && $at->lte($latest))));

        return ContentItem::query()
            ->whereIn('id', $times->keys())
            ->whereDoesntHave('deliveries', fn (Builder $q) => $q->where('channel', $this->channel()))
            ->with(['subject', 'deliveries'])
            ->orderBy('id')
            ->get()
            ->filter(fn (ContentItem $item) => $this->actions->canRecordPost($item, $this->channel()))
            ->map(fn (ContentItem $item) => ['item' => $item, 'at' => $times[$item->id]])
            ->sortBy(fn (array $entry) => $entry['at']->getTimestamp())
            ->values()
            ->toBase();
    }

    /**
     * The times chosen by hand, keyed by content item id. One too close for
     * the platform to hold is sent when its minute comes.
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
     * Pieces posted or scheduled on another channel first: this one goes
     * out at the same time, or as soon as it can when that has passed.
     * Keyed by content item id.
     *
     * @param  list<string>  $types
     * @return Collection<int, CarbonImmutable>
     */
    private function outElsewhere(array $types, CarbonImmutable $earliest, CarbonImmutable $latest): Collection
    {
        return Delivery::query()
            ->posted()
            ->whereNot('channel', $this->channel())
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
    protected function claim(ContentItem $item, CarbonImmutable $at): ?ShouldQueue
    {
        $delivery = $item->deliveries()->firstOrCreate(
            ['channel' => $this->channel()],
            ['status' => 'processing', 'scheduled_at' => $at->utc()],
        );

        return $delivery->wasRecentlyCreated ? $this->jobFor($delivery, $at) : null;
    }

    /**
     * An upload interrupted by a restart leaves no outcome behind. Show it as
     * failed, so it does not look sent and does not hold up the ones after it.
     */
    public function failCutOffUploads(): void
    {
        Delivery::query()
            ->where('channel', $this->channel())
            ->where('status', 'processing')
            ->where('updated_at', '<', $this->cutOffBefore())
            ->get()
            ->each(fn (Delivery $delivery) => $delivery->update(['status' => 'failed', 'error' => $this->cutOffMessage(), 'scheduled_at' => null]));
    }

    protected function cutOffBefore(): CarbonImmutable
    {
        return CarbonImmutable::now()->subMinutes(self::CUT_OFF_AFTER);
    }

    protected function cutOffMessage(): string
    {
        return __('The upload was cut off. Check :channel before trying again.', ['channel' => $this->channelName()]);
    }

    private function problemKey(): string
    {
        return $this->channel().':connection-problem';
    }
}
