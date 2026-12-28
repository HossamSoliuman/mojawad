<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\ContentItem;
use App\Models\Delivery;
use App\Models\VideoClip;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * What the shorts page needs to send a short out: the posting plan that books
 * approved shorts into daily slots, the texts to paste on each platform and
 * which channels a short still misses.
 */
class ShortDesk
{
    public function __construct(private VideoCardService $cards) {}

    /**
     * Keys of the active channels shorts are posted to by hand.
     *
     * @return Collection<int, string>
     */
    public function manualChannels(): Collection
    {
        return Channel::targetsFor('short')->reject->isAuto()->pluck('key')->values();
    }

    public function timezone(): string
    {
        return (string) config('clips.schedule.timezone', config('app.timezone'));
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
     * The planned slot of every approved short not posted anywhere yet, keyed
     * by content item id, in approval order. A time chosen by hand is kept and
     * the others are planned around it. Slots already held by shorts
     * posted or scheduled on a platform from today on are skipped, and one
     * whose upload failed or was deleted gets no slot until it is tried again,
     * unless another channel still sends it by itself. Worked out live, so it
     * re-plans whenever the queue changes.
     *
     * @return Collection<int, CarbonImmutable>
     */
    public function slots(): Collection
    {
        $ready = ContentItem::query()
            ->ofType('short')
            ->inStage('ready')
            ->stillToSend(Channel::autoPostKeys('short'))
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
        $earliest = CarbonImmutable::now($this->timezone())->addMinutes((int) config('clips.schedule.lead_minutes', 15));
        $plan = collect();
        $day = $this->today();
        $lastDay = $day->addDays((int) config('clips.schedule.days_ahead', 90));

        while ($plan->count() < $waiting->count() && $day->lte($lastDay)) {
            $free = $this->freeSlotsOn($day, $held->get($day->toDateString(), collect()));

            foreach ($free as $slot) {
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
     * The texts to paste when uploading a short: a YouTube title and
     * description, a TikTok caption and a Facebook reel text.
     *
     * @return array{youtube_title: string, youtube_description: string, tiktok_caption: string, facebook_text: string}
     */
    public function copy(VideoClip $clip): array
    {
        $tilawa = $clip->tilawa;
        $qari = $tilawa?->qari?->name_ar;
        $headline = trim((string) $clip->caption_ar) ?: trim(($tilawa?->title_ar ?? '').($qari ? ' | '.$qari : ''));
        $invite = fn (string $source): string => __('Listen to the full recitation on Mojawad:', [], 'ar')."\n".$this->listenLink($clip, $source);
        $tags = '#القرآن_الكريم #تلاوة #مجود #quran';

        return [
            'youtube_title' => Str::limit($headline, 85, '').' #shorts',
            'youtube_description' => $headline."\n\n".$invite('youtube')."\n\n".$tags.' #shorts',
            'tiktok_caption' => $headline."\n".$tags,
            'facebook_text' => $headline."\n\n".$invite('facebook')."\n\n".$tags,
        ];
    }

    /**
     * The recitation's page on the site, tagged with the platform the visit
     * comes from.
     */
    public function listenLink(VideoClip $clip, string $source): string
    {
        $tilawa = $clip->tilawa;

        if ($tilawa === null || $tilawa->status !== 'active') {
            return url('/');
        }

        return route('tilawa.show', $tilawa).'?'.http_build_query(['utm_source' => $source] + (array) config('clips.utm'));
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
            'tiktok' => 'https://www.tiktok.com/tiktokstudio/upload',
            'facebook' => $facebookHandle
                ? 'https://'.preg_replace('#^https?://#', '', $facebookHandle)
                : 'https://www.facebook.com',
        ];
    }

    /**
     * The rendered video on disk, if it is there.
     */
    public function videoPath(VideoClip $clip): ?string
    {
        $disk = Storage::disk(config('clips.disk'));

        if (! $clip->output_path || ! $disk->exists($clip->output_path)) {
            return null;
        }

        $path = realpath($disk->path($clip->output_path));

        return $path === false ? null : $path;
    }

    /**
     * The manual channels an approved short has not been posted to yet.
     *
     * @return Collection<int, string>
     */
    public function missingChannels(ContentItem $item): Collection
    {
        $posted = $item->deliveries->filter(fn (Delivery $delivery) => $delivery->isPosted())->pluck('channel');

        return $this->manualChannels()->diff($posted)->values();
    }

    /**
     * Narrow a shorts query to the ones still missing a manual channel.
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
     * When each short already out or booked from today on goes live, one time
     * per short (its earliest), in local time.
     *
     * @return Collection<int, CarbonImmutable>
     */
    private function heldTimes(): Collection
    {
        $from = $this->today()->utc();
        $channels = $this->manualChannels()->all();

        return Delivery::query()
            ->whereIn('channel', $channels)
            ->whereHas('contentItem', fn (Builder $q) => $q->where('type', 'short'))
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('status', 'completed')->where('published_at', '>=', $from))
                ->orWhere(fn (Builder $q) => $q->whereNot('status', 'completed')->where('scheduled_at', '>=', $from)))
            ->get(['content_item_id', 'status', 'published_at', 'scheduled_at'])
            ->groupBy('content_item_id')
            ->map(fn (Collection $deliveries) => $deliveries
                ->map(fn (Delivery $delivery) => $delivery->status === 'completed' ? $delivery->published_at : $delivery->scheduled_at)
                ->filter()
                ->min())
            ->filter()
            ->map(fn ($at) => CarbonImmutable::instance($at)->setTimezone($this->timezone()))
            ->values();
    }

    /**
     * A day's slots, less the one nearest to each short already held that day.
     *
     * @param  Collection<int, CarbonImmutable>  $held
     * @return list<CarbonImmutable>
     */
    private function freeSlotsOn(CarbonImmutable $day, Collection $held): array
    {
        $slots = array_map(
            fn (string $time) => $day->setTimeFromTimeString($time),
            (array) config('clips.schedule.daily', ['13:00', '21:00']),
        );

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
