<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\ScopesVisits;
use App\Services\VisitInsights;
use App\Services\VisitStats;
use App\Support\PageTitles;
use App\Support\VisitSource;
use App\Support\VisitText;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Who comes to the public site and from where, what they do there and how
 * well the site answers them. One period and one country scope every section.
 */
class Visits extends Component
{
    use ScopesVisits;

    public const SECTIONS = ['overview', 'countries', 'sources', 'habits', 'speed'];

    public const PERIODS = [1, 7, 30, 90, 365];

    /** The visitors' colour and the site's, wherever the two are shown side by side. */
    public const VISITOR_COLOUR = '#c08a1e';

    public const SITE_COLOUR = '#12814a';

    /** The sound's line beside the page's own, on the speed chart. */
    public const SOUND_COLOUR = '#6d4fc2';

    /** A step where the site does its part less often than this is a weak point. */
    private const WEAK_BELOW = 80;

    #[Locked]
    public string $section = 'overview';

    #[Url(except: 30)]
    public int $days = 30;

    public function mount(): void
    {
        abort_unless(in_array($this->section, self::SECTIONS, true), 404);

        if (! request()->query->has('days')) {
            $this->days = (int) session('admin.visits.days', 30);
        }

        $this->choosePeriod($this->days);
    }

    public function choosePeriod(int $days): void
    {
        $this->days = in_array($days, self::PERIODS, true) ? $days : 30;
        session()->put('admin.visits.days', $this->days);
    }

    #[Computed]
    public function stats(): VisitStats
    {
        return VisitStats::lastDays($this->days, $this->country);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function totals(): array
    {
        return $this->stats->totals();
    }

    /**
     * The headline numbers, each with its change since the period before.
     *
     * @return list<array{icon: string, label: string, value: string, change: ?int}>
     */
    #[Computed]
    public function headlines(): array
    {
        $now = $this->totals;
        $before = $this->stats->previous();
        $old = $before?->totals();

        return [
            ['icon' => 'fas fa-users', 'label' => __('Visitors'), 'value' => number_format($now['visitors']), 'change' => VisitStats::change($now['visitors'], $old['visitors'] ?? null)],
            ['icon' => 'fas fa-door-open', 'label' => __('Visits'), 'value' => number_format($now['visits']), 'change' => VisitStats::change($now['visits'], $old['visits'] ?? null)],
            ['icon' => 'fas fa-headphones', 'label' => __('Time listened'), 'value' => VisitText::duration($now['listen_seconds']), 'change' => VisitStats::change($now['listen_seconds'], $old['listen_seconds'] ?? null)],
            ['icon' => 'fas fa-hourglass-half', 'label' => __('Listening per listener'), 'value' => VisitText::duration($this->stats->listeningPerListener()), 'change' => VisitStats::change($this->stats->listeningPerListener(), $before?->listeningPerListener())],
        ];
    }

    /**
     * @return list<array{tone: string, icon: string, text: string, link: ?string}>
     */
    #[Computed]
    public function insights(): array
    {
        return VisitInsights::of($this->stats);
    }

    /**
     * @return array{labels: list<string>, series: list<array{label: string, color: string, values: list<int>}>}
     */
    #[Computed]
    public function trend(): array
    {
        $trend = collect($this->stats->trend());

        return [
            'labels' => $trend->pluck('at')->all(),
            'series' => [
                ['label' => __('Visits'), 'color' => self::VISITOR_COLOUR, 'values' => $trend->pluck('visits')->all()],
                ['label' => __('Visits that listened'), 'color' => self::SITE_COLOUR, 'values' => $trend->pluck('listened')->all()],
            ],
        ];
    }

    /**
     * The speed of each day, in seconds.
     *
     * @return array{labels: list<string>, unit: string, series: list<array{label: string, color: string, values: list<?float>}>}
     */
    #[Computed]
    public function speedTrend(): array
    {
        $trend = collect($this->stats->speedTrend());
        $seconds = fn (string $measure): array => $trend->pluck($measure)->map(fn (int|float|null $ms): ?float => $ms === null ? null : round($ms / 1000, 2))->all();

        return [
            'labels' => $trend->pluck('at')->all(),
            'unit' => __(':s sec', ['s' => '#']),
            'series' => [
                ['label' => __('Page opens in'), 'color' => self::SITE_COLOUR, 'values' => $seconds('page')],
                ['label' => __('Sound starts in'), 'color' => self::SOUND_COLOUR, 'values' => $seconds('sound')],
            ],
        ];
    }

    /**
     * The steps of a visit with their wording, the site's weakest one marked.
     * With a country chosen, `world` holds the same step for all countries.
     *
     * @return array<string, array<string, mixed>>
     */
    #[Computed]
    public function mirror(): array
    {
        $steps = $this->stats->mirror();
        $world = $this->country !== '' ? $this->stats->everywhere()->mirror() : [];

        $weakest = collect($steps)
            ->filter(fn (array $step): bool => $step['samples'] >= config('visits.enough_samples') && $step['site'] < self::WEAK_BELOW)
            ->sortBy('site')
            ->keys()
            ->first();

        $words = [
            'arrive' => ['fas fa-door-open', __('came to the site'), __('of pages opened fast')],
            'explore' => ['fas fa-compass', __('opened another page'), __('of next pages came up at once')],
            'search' => ['fas fa-magnifying-glass', __('searched'), __('of searches found something')],
            'play' => ['fas fa-play', __('pressed play'), __('of plays were heard within two seconds')],
            'listen' => ['fas fa-headphones', __('listened for five minutes or more'), __('of listeners heard it without a cut')],
            'return' => ['fas fa-rotate-left', __('had been here before'), __('of visits met no error')],
        ];

        return collect($steps)->map(fn (array $step, string $key): array => $step + [
            'icon' => $words[$key][0],
            'did' => $words[$key][1],
            'answered' => $words[$key][2],
            'weakest' => $key === $weakest,
            'world' => $world[$key] ?? null,
        ])->all();
    }

    #[Computed]
    public function countries(): Collection
    {
        return $this->stats->countries();
    }

    /**
     * The chosen country beside the whole world.
     *
     * @return list<array{label: string, here: string, world: string}>
     */
    #[Computed]
    public function comparison(): array
    {
        $here = $this->countries->firstWhere('code', $this->country);

        if ($here === null) {
            return [];
        }

        $world = $this->stats->everywhere();
        $steps = $world->mirror();

        return [
            ['label' => __('Pressed play'), 'here' => VisitText::percent($here['played']), 'world' => VisitText::percent($steps['play']['visitors'])],
            ['label' => __('Came back'), 'here' => VisitText::percent($here['returning']), 'world' => VisitText::percent($steps['return']['visitors'])],
            ['label' => __('Listening per listener'), 'here' => VisitText::duration($here['average_listen']), 'world' => VisitText::duration($world->listeningPerListener())],
            ['label' => __('Page opens in'), 'here' => VisitText::seconds($here['page_ms']), 'world' => VisitText::seconds($steps['arrive']['typical'])],
            ['label' => __('Sound starts in'), 'here' => VisitText::seconds($here['sound_ms']), 'world' => VisitText::seconds($steps['play']['typical'])],
            ['label' => __('Most heard reciter'), 'here' => $here['qari']?->name ?? '—', 'world' => $world->topQaris(1)->first()['qari']->name ?? '—'],
            ['label' => __('Busiest hour, their time'), 'here' => $this->busiestHour($this->stats), 'world' => $this->busiestHour($world)],
            ['label' => __('Mostly come from'), 'here' => VisitSource::label($this->stats->sources(1)->first()['source']), 'world' => VisitSource::label($world->sources(1)->first()['source'])],
            ['label' => __('Mostly on'), 'here' => VisitText::deviceName((string) $this->stats->split('device')->keys()->first()), 'world' => VisitText::deviceName((string) $world->split('device')->keys()->first())],
        ];
    }

    /**
     * The hour of their own day most visits start in.
     */
    private function busiestHour(VisitStats $stats): string
    {
        $hours = $stats->hours();

        return max($hours) > 0 ? sprintf('%02d:00', array_search(max($hours), $hours, true)) : '—';
    }

    #[Computed]
    public function live(): Collection
    {
        return VisitStats::live();
    }

    /**
     * @param  Collection<int, array{path: ?string}>  $rows
     * @return array<string, string>
     */
    public function titles(Collection $rows): array
    {
        return PageTitles::for($rows->pluck('path')->filter());
    }

    public function render(): View
    {
        return view('livewire.admin.visits');
    }
}
