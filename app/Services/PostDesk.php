<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\ContentItem;
use App\Models\Delivery;
use App\Models\FacebookPost;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What the posts page needs to send a post out: the posting plan that books
 * approved posts into the cadence's slots, the texts to paste on each
 * platform and which channels a post still misses.
 */
class PostDesk
{
    public function __construct(private VideoCardService $cards) {}

    /**
     * Keys of the active channels posts are posted to by hand.
     *
     * @return Collection<int, string>
     */
    public function manualChannels(): Collection
    {
        return Channel::targetsFor('post')->reject->isAuto()->pluck('key')->values();
    }

    public function timezone(): string
    {
        return (string) config('publishing.facebook.cadence.timezone', config('app.timezone'));
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone())->startOfDay();
    }

    public function dayLabel(CarbonImmutable $date): string
    {
        $today = $this->today();

        return match (true) {
            $date->isSameDay($today) => __('Today'),
            $date->isSameDay($today->addDay()) => __('Tomorrow'),
            default => $date->locale(app()->getLocale())->translatedFormat('l'),
        };
    }

    /**
     * The cadence's times on a day, in order.
     *
     * @return list<string>
     */
    public function timesOn(CarbonImmutable $day): array
    {
        $times = (array) config('publishing.facebook.cadence.'.($day->isFriday() ? 'friday' : 'daily'), []);
        sort($times);

        return array_values(array_map('strval', $times));
    }

    /**
     * How many posts a week of the cadence holds.
     */
    public function weekly(): int
    {
        $start = $this->today()->startOfWeek();

        return collect(range(0, 6))->sum(fn (int $offset) => count($this->timesOn($start->addDays($offset))));
    }

    /**
     * The planned slot of every approved post not posted anywhere yet, keyed
     * by content item id, in approval order. A time chosen by hand is kept and
     * the others are planned around it. Slots already held by posts out
     * or scheduled on a platform from today on are skipped. Worked out live,
     * so it re-plans whenever the queue changes.
     *
     * @return Collection<int, CarbonImmutable>
     */
    public function slots(): Collection
    {
        $ready = ContentItem::query()
            ->ofType('post')
            ->inStage('ready')
            ->orderBy('approved_at')
            ->orderBy('id')
            ->get(['id', 'slot_at']);

        $chosen = $ready
            ->filter(fn (ContentItem $item) => $item->chosenSlot() !== null)
            ->mapWithKeys(fn (ContentItem $item) => [$item->id => $item->chosenSlot()->setTimezone($this->timezone())])
            ->toBase();
        $waiting = $ready->pluck('id')->diff($chosen->keys())->values();

        if ($waiting->isEmpty()) {
            return $chosen;
        }

        $held = $this->heldTimes()->concat($chosen->values())->groupBy(fn (CarbonImmutable $at) => $at->toDateString());
        $earliest = CarbonImmutable::now($this->timezone())->addMinutes((int) config('publishing.facebook.cadence.lead_minutes', 15));
        $plan = collect();
        $day = $this->today();
        $lastDay = $day->addDays((int) config('publishing.facebook.cadence.horizon_days', 180));

        while ($plan->count() < $waiting->count() && $day->lte($lastDay)) {
            foreach ($this->freeSlotsOn($day, $held->get($day->toDateString(), collect())) as $slot) {
                if ($slot->lt($earliest)) {
                    continue;
                }

                $plan->put($waiting[$plan->count()], $slot);

                if ($plan->count() === $waiting->count()) {
                    break;
                }
            }

            $day = $day->addDay();
        }

        return $chosen->union($plan);
    }

    /**
     * The text to paste on each platform. Instagram does not open links in a
     * caption, so its text never carries one.
     *
     * @return array{facebook: string, instagram: string}
     */
    public function copy(FacebookPost $post): array
    {
        return [
            'facebook' => $post->publishText('facebook'),
            'instagram' => $post->fullText(),
        ];
    }

    /**
     * Where each platform's manual posting starts.
     *
     * @return array<string, string>
     */
    public function uploadLinks(): array
    {
        $facebookHandle = $this->cards->social()['facebook'] ?? null;

        return [
            'facebook' => $facebookHandle
                ? 'https://'.preg_replace('#^https?://#', '', $facebookHandle)
                : 'https://www.facebook.com',
            'instagram' => 'https://www.instagram.com/',
        ];
    }

    /**
     * The post's image on disk, if it is there.
     */
    public function imagePath(FacebookPost $post): ?string
    {
        if (! $post->hasImage()) {
            return null;
        }

        $path = realpath($post->imagePath());

        return $path === false ? null : $path;
    }

    /**
     * The manual channels an approved post has not been posted to yet.
     *
     * @return Collection<int, string>
     */
    public function missingChannels(ContentItem $item): Collection
    {
        $posted = $item->deliveries->filter(fn (Delivery $delivery) => $delivery->isPosted())->pluck('channel');

        return $this->manualChannels()->diff($posted)->values();
    }

    /**
     * Narrow a posts query to the ones still missing a manual channel.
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

    /**
     * When each post already out or scheduled on a platform from today on
     * goes live, one time per post (its earliest), in local time.
     *
     * @return Collection<int, CarbonImmutable>
     */
    private function heldTimes(): Collection
    {
        return Delivery::query()
            ->whereIn('channel', $this->manualChannels()->all())
            ->whereHas('contentItem', fn (Builder $q) => $q->where('type', 'post'))
            ->posted()
            ->where('published_at', '>=', $this->today()->utc())
            ->get(['content_item_id', 'published_at'])
            ->groupBy('content_item_id')
            ->map(fn (Collection $deliveries) => $deliveries->pluck('published_at')->filter()->min())
            ->filter()
            ->map(fn ($at) => CarbonImmutable::instance($at)->setTimezone($this->timezone()))
            ->values();
    }

    /**
     * A day's slots, less the one nearest to each post already held that day.
     *
     * @param  Collection<int, CarbonImmutable>  $held
     * @return list<CarbonImmutable>
     */
    private function freeSlotsOn(CarbonImmutable $day, Collection $held): array
    {
        $slots = array_map(fn (string $time) => $day->setTimeFromTimeString($time), $this->timesOn($day));

        foreach ($held as $at) {
            if ($slots === []) {
                break;
            }

            $nearest = collect($slots)->sortBy(fn (CarbonImmutable $slot) => abs($slot->diffInSeconds($at, true)))->keys()->first();
            unset($slots[$nearest]);
            $slots = array_values($slots);
        }

        return $slots;
    }
}
