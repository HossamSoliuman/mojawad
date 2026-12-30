<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\ContentItem;
use App\Models\Delivery;
use App\Models\Tilawa;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What the long videos page needs to send a video out: the posting plan that
 * books approved videos into daily slots, the texts to paste on each platform
 * and which of the channels a video still misses.
 */
class LongVideoDesk
{
    public function __construct(
        private PostingScheduler $scheduler,
        private VideoCardService $cards,
        private YoutubeTexts $youtube,
    ) {}

    /**
     * Keys of the active channels long videos are posted to by hand.
     *
     * @return Collection<int, string>
     */
    public function manualChannels(): Collection
    {
        return Channel::targetsFor('long_video')->reject->isAuto()->pluck('key')->values();
    }

    /**
     * Every approved video booked into its posting slot, around the posts
     * already out or scheduled on the platforms and the times chosen by hand
     * (both marked in progress), soonest first. One whose upload failed gets
     * no slot until it is tried again, unless another channel still sends it
     * by itself. Worked out live, so it re-plans whenever the queue changes.
     *
     * @return Collection<int, array{tilawa: Tilawa, at: CarbonImmutable, kahf: bool, in_progress: bool, posted: bool}>
     */
    public function plan(): Collection
    {
        [$inProgress, $waiting] = $this->stageQuery('publishing')
            ->oldest()
            ->oldest('id')
            ->get()
            ->partition(fn (Tilawa $tilawa) => $this->postedDeliveries($tilawa)->isNotEmpty());

        $autoChannels = Channel::autoPostKeys('long_video');
        $waiting = $waiting->reject(fn (Tilawa $tilawa) => $tilawa->deliveries->contains(fn (Delivery $delivery) => $delivery->isStopped())
            && array_diff($autoChannels, $tilawa->deliveries->pluck('channel')->all()) === []);

        $chosenSlots = $this->chosenSlots($waiting);
        [$chosen, $waiting] = $waiting->partition(fn (Tilawa $tilawa) => $chosenSlots->has($tilawa->id));

        /**
         * A half-posted video from an earlier day holds today's slot until it is
         * finished by hand, which would keep auto posting from ever sending the next.
         */
        if ($autoChannels !== []) {
            $inProgress = $inProgress->reject(fn (Tilawa $tilawa) => $this->goesLiveAt($tilawa)?->lt($this->scheduler->today()));
        }

        $inProgress = $inProgress
            ->sortBy(fn (Tilawa $tilawa) => $this->postedDeliveries($tilawa)->min(fn (Delivery $delivery) => $delivery->published_at?->getTimestamp()))
            ->values();

        $booked = $inProgress->map(fn (Tilawa $tilawa) => ['tilawa' => $tilawa, 'at' => $this->goesLiveAt($tilawa), 'posted' => false])
            ->concat($this->postedFromToday()->map(fn (Tilawa $tilawa) => ['tilawa' => $tilawa, 'at' => $this->goesLiveAt($tilawa), 'posted' => true]))
            ->concat($chosen->map(fn (Tilawa $tilawa) => ['tilawa' => $tilawa, 'at' => $chosenSlots[$tilawa->id], 'posted' => false]));

        return $this->scheduler->plan($waiting->values(), $booked->values(), $this->recentlyPosted(), skipPassed: $autoChannels !== []);
    }

    /**
     * The planned slot of each recitation, keyed by recitation id.
     *
     * @return Collection<int, array{tilawa: Tilawa, at: CarbonImmutable, kahf: bool, in_progress: bool, posted: bool}>
     */
    public function slots(): Collection
    {
        return $this->plan()->keyBy(fn (array $entry) => $entry['tilawa']->id);
    }

    public function dayLabel(CarbonImmutable $date): string
    {
        return $this->scheduler->dayLabel($date);
    }

    public function timezone(): string
    {
        return (string) config('publishing.schedule.timezone', config('app.timezone'));
    }

    /**
     * The texts to paste when uploading: a YouTube title and description and
     * one Facebook post.
     *
     * @return array{youtube_title: string, youtube_description: string, facebook_text: string}
     */
    public function copy(Tilawa $tilawa): array
    {
        $shareText = implode("\n\n", array_filter([
            __('A moving recitation from :title, in the voice of :qari. Listen with your heart. ✨', [
                'title' => $tilawa->title_ar,
                'qari' => $tilawa->qari?->name ?? __('an outstanding reciter'),
            ]),
            trim($tilawa->title_ar."\n".($tilawa->qari?->name ?? '')),
            '#القرآن_الكريم #تلاوة #مجود',
        ]));

        return [
            'youtube_title' => $this->youtube->title($tilawa),
            'youtube_description' => $this->youtube->description($tilawa),
            'facebook_text' => $shareText,
        ];
    }

    /**
     * Where each platform's manual upload starts.
     *
     * @return array<string, string>
     */
    public function uploadLinks(): array
    {
        $facebookHandle = $this->cards->social()['facebook'] ?? null;

        return [
            'youtube' => 'https://www.youtube.com/upload',
            'facebook' => $facebookHandle
                ? 'https://'.preg_replace('#^https?://#', '', $facebookHandle)
                : 'https://www.facebook.com',
        ];
    }

    /**
     * The manual channels an approved video has not been posted to yet.
     *
     * @return Collection<int, string>
     */
    public function missingChannels(ContentItem $item): Collection
    {
        $posted = $item->deliveries->filter(fn (Delivery $delivery) => $delivery->isPosted())->pluck('channel');

        return $this->manualChannels()->diff($posted)->values();
    }

    /**
     * Narrow a long-video query to the ones still missing a manual channel.
     *
     * @param  Builder<ContentItem>  $query
     * @return Builder<ContentItem>
     */
    public function scopeMissingChannel(Builder $query): Builder
    {
        $channels = $this->manualChannels();

        return $query->where(function (Builder $query) use ($channels): void {
            foreach ($channels as $channel) {
                $query->orWhereDoesntHave('deliveries', fn (Builder $q) => $q->where('channel', $channel)->posted());
            }
        });
    }

    private function stageQuery(string $stage): Builder
    {
        return Tilawa::query()
            ->where('production_stage', $stage)
            ->with(['qari', 'deliveries']);
    }

    /**
     * @return Collection<int, Delivery>
     */
    private function postedDeliveries(Tilawa $tilawa): Collection
    {
        return $tilawa->deliveries
            ->whereIn('channel', $this->manualChannels()->all())
            ->where('status', 'completed');
    }

    /**
     * The times chosen by hand for these recitations, keyed by recitation id.
     *
     * @param  Collection<int, Tilawa>  $tilawat
     * @return Collection<int, CarbonImmutable>
     */
    private function chosenSlots(Collection $tilawat): Collection
    {
        return ContentItem::query()
            ->ofType('long_video')
            ->withChosenSlot()
            ->whereIn('tilawa_id', $tilawat->pluck('id'))
            ->get(['id', 'tilawa_id', 'slot_at'])
            ->mapWithKeys(fn (ContentItem $item) => [$item->tilawa_id => $item->chosenSlot()])
            ->toBase();
    }

    private function goesLiveAt(Tilawa $tilawa): ?CarbonImmutable
    {
        $first = $this->postedDeliveries($tilawa)->pluck('published_at')->filter()->min();

        return $first ? CarbonImmutable::instance($first) : null;
    }

    /**
     * Videos posted everywhere that go live today or later, so the slots they
     * hold are not booked twice.
     *
     * @return Collection<int, Tilawa>
     */
    private function postedFromToday(): Collection
    {
        return $this->stageQuery('published')
            ->whereHas('deliveries', $this->postedComparedToToday('>='))
            ->whereDoesntHave('deliveries', $this->postedComparedToToday('<'))
            ->get();
    }

    /**
     * The latest videos that went live before today, oldest first.
     *
     * @return Collection<int, Tilawa>
     */
    private function recentlyPosted(): Collection
    {
        $channels = $this->manualChannels()->all();
        $posted = fn (Builder $q) => $q->whereIn('channel', $channels)->where('status', 'completed');

        return Tilawa::query()
            ->where('production_stage', 'published')
            ->whereHas('deliveries', $this->postedComparedToToday('<'))
            ->withMax(['deliveries as last_posted_at' => $posted], 'published_at')
            ->orderByDesc('last_posted_at')
            ->orderByDesc('id')
            ->limit(PublishingMixer::RECENT_POSTS)
            ->get()
            ->reverse()
            ->values();
    }

    private function postedComparedToToday(string $operator): Closure
    {
        $startOfToday = $this->scheduler->today()->utc();
        $channels = $this->manualChannels()->all();

        return fn (Builder $q) => $q->whereIn('channel', $channels)
            ->where('status', 'completed')
            ->where('published_at', $operator, $startOfToday);
    }
}
