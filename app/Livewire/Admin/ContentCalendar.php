<?php

namespace App\Livewire\Admin;

use App\Models\Channel;
use App\Models\Delivery;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Every delivery on one month grid, across all channels: posted, scheduled
 * on a platform or booked into a slot. Days run in the posting timezone.
 */
class ContentCalendar extends Component
{
    #[Url(except: '')]
    public string $month = '';

    #[Url(except: '')]
    public string $channel = '';

    public function mount(): void
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $this->month)) {
            $this->month = '';
        }
    }

    public function start(): CarbonImmutable
    {
        $tz = ContentBoard::scheduleTimezone();

        return $this->month !== ''
            ? CarbonImmutable::createFromFormat('Y-m-d', $this->month.'-01', $tz)->startOfDay()
            : CarbonImmutable::now($tz)->startOfMonth();
    }

    /**
     * Weeks of the grid, Saturday first, each a list of days.
     *
     * @return list<list<CarbonImmutable>>
     */
    #[Computed]
    public function weeks(): array
    {
        $first = $this->start()->startOfWeek(CarbonImmutable::SATURDAY);
        $last = $this->start()->endOfMonth()->endOfWeek(CarbonImmutable::FRIDAY);

        $days = [];
        for ($day = $first; $day->lte($last); $day = $day->addDay()) {
            $days[] = $day;
        }

        return array_chunk($days, 7);
    }

    /**
     * Deliveries of the visible grid keyed by local date (Y-m-d).
     *
     * @return Collection<string, Collection<int, Delivery>>
     */
    #[Computed]
    public function byDay(): Collection
    {
        $weeks = $this->weeks;
        $from = $weeks[0][0]->utc();
        $to = end($weeks)[6]->endOfDay()->utc();
        $tz = ContentBoard::scheduleTimezone();

        return Delivery::query()
            ->with('contentItem')
            ->when($this->channel !== '', fn (Builder $q) => $q->where('channel', $this->channel))
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('status', 'completed')->whereBetween('published_at', [$from, $to]))
                ->orWhere(fn (Builder $q) => $q->where('status', '!=', 'completed')->whereBetween('scheduled_at', [$from, $to])))
            ->get()
            ->filter(fn (Delivery $delivery) => $delivery->contentItem !== null && $delivery->goesOutAt() !== null)
            ->sortBy(fn (Delivery $delivery) => $delivery->goesOutAt())
            ->groupBy(fn (Delivery $delivery) => $delivery->goesOutAt()->timezone($tz)->format('Y-m-d'));
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Channel>
     */
    #[Computed]
    public function channels(): \Illuminate\Database\Eloquent\Collection
    {
        return Channel::query()->ordered()->get();
    }

    public function previous(): void
    {
        $this->month = $this->start()->subMonth()->format('Y-m');
    }

    public function next(): void
    {
        $this->month = $this->start()->addMonth()->format('Y-m');
    }

    public function today(): void
    {
        $this->month = '';
    }

    public function render(): View
    {
        return view('livewire.admin.content-calendar', [
            'tz' => ContentBoard::scheduleTimezone(),
        ]);
    }
}
