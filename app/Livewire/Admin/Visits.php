<?php

namespace App\Livewire\Admin;

use App\Services\VisitStats;
use App\Support\Country;
use App\Support\PageTitles;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Who comes to the public site and from where, what they do there and how
 * well the site answers them. One period and one country scope every section.
 */
class Visits extends Component
{
    public const SECTIONS = [
        'overview' => 'fas fa-arrows-left-right',
        'countries' => 'fas fa-earth-africa',
        'habits' => 'fas fa-headphones',
        'speed' => 'fas fa-gauge-high',
    ];

    public const PERIODS = [1, 7, 30, 90, 365];

    /** The visitors' colour and the site's, wherever the two are shown side by side. */
    public const VISITOR_COLOUR = '#c08a1e';

    public const SITE_COLOUR = '#12814a';

    /** A step where the site does its part less often than this is a weak point. */
    private const WEAK_BELOW = 80;

    #[Url(as: 'tab', except: 'overview')]
    public string $section = 'overview';

    #[Url(except: 30)]
    public int $days = 30;

    #[Url(except: '')]
    public string $country = '';

    public function boot(): void
    {
        abort_unless((bool) auth()->user()?->hasRole('admin'), 403);
    }

    public function mount(): void
    {
        $this->section = array_key_exists($this->section, self::SECTIONS) ? $this->section : 'overview';
        $this->updatedDays();
        $this->updatedCountry();
    }

    public function updatedDays(): void
    {
        $this->days = in_array($this->days, self::PERIODS, true) ? $this->days : 30;
    }

    public function updatedCountry(): void
    {
        $this->country = preg_match('/^[A-Z][A-Z0-9]$/', $this->country) ? $this->country : '';
    }

    public function open(string $section): void
    {
        abort_unless(array_key_exists($section, self::SECTIONS), 404);

        $this->section = $section;
    }

    public function choosePeriod(int $days): void
    {
        $this->days = $days;
        $this->updatedDays();
    }

    /**
     * Narrow the page to a country; the same one again opens it back up.
     */
    public function chooseCountry(string $code): void
    {
        $this->country = $code === $this->country ? '' : $code;
        $this->updatedCountry();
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
        $before = $this->stats->previous()?->totals();
        $perListener = fn (array $totals): int => $totals['listeners'] > 0 ? (int) round($totals['listen_seconds'] / $totals['listeners']) : 0;
        $change = fn (int $new, ?int $old): ?int => $old ? (int) round(($new - $old) / $old * 100) : null;

        return [
            ['icon' => 'fas fa-users', 'label' => __('Visitors'), 'value' => number_format($now['visitors']), 'change' => $change($now['visitors'], $before['visitors'] ?? null)],
            ['icon' => 'fas fa-door-open', 'label' => __('Visits'), 'value' => number_format($now['visits']), 'change' => $change($now['visits'], $before['visits'] ?? null)],
            ['icon' => 'fas fa-headphones', 'label' => __('Time listened'), 'value' => self::duration($now['listen_seconds']), 'change' => $change($now['listen_seconds'], $before['listen_seconds'] ?? null)],
            ['icon' => 'fas fa-hourglass-half', 'label' => __('Listening per listener'), 'value' => self::duration($perListener($now)), 'change' => $change($perListener($now), $before ? $perListener($before) : null)],
        ];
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
     * @return array<string, string> country names by code
     */
    #[Computed]
    public function countryChoices(): array
    {
        return $this->countries->pluck('code')->filter()
            ->when($this->country !== '', fn (Collection $codes) => $codes->push($this->country))
            ->unique()
            ->mapWithKeys(fn (string $code): array => [$code => Country::name($code)])
            ->all();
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
        $totals = $world->totals();
        $steps = $world->mirror();

        return [
            ['label' => __('Pressed play'), 'here' => self::percent($here['played']), 'world' => self::percent($steps['play']['visitors'])],
            ['label' => __('Came back'), 'here' => self::percent($here['returning']), 'world' => self::percent($steps['return']['visitors'])],
            ['label' => __('Listening per listener'), 'here' => self::duration($here['average_listen']), 'world' => self::duration($totals['listeners'] > 0 ? (int) round($totals['listen_seconds'] / $totals['listeners']) : 0)],
            ['label' => __('Page opens in'), 'here' => self::seconds($here['page_ms']), 'world' => self::seconds($steps['arrive']['typical'])],
            ['label' => __('Sound starts in'), 'here' => self::seconds($here['sound_ms']), 'world' => self::seconds($steps['play']['typical'])],
        ];
    }

    /**
     * The hour of their own day most visits start in.
     */
    #[Computed]
    public function busiestHour(): ?string
    {
        $hours = $this->stats->hours();

        return max($hours) > 0 ? sprintf('%02d:00', array_search(max($hours), $hours, true)) : null;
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

    public static function sectionName(string $section): string
    {
        return match ($section) {
            'countries' => __('Countries'),
            'habits' => __('What they do'),
            'speed' => __('Speed'),
            default => __('Visitor and site'),
        };
    }

    public static function periodName(int $days): string
    {
        return match ($days) {
            1 => __('Today'),
            7 => __('7 days'),
            90 => __('90 days'),
            365 => __('Year'),
            default => __('30 days'),
        };
    }

    public static function deviceName(string $device): string
    {
        return match ($device) {
            'mobile' => __('Phone'),
            'tablet' => __('Tablet'),
            'desktop' => __('Computer'),
            default => __('Unknown'),
        };
    }

    /**
     * @return array{0: string, 1: string} its icon and its name
     */
    public static function action(string $name): array
    {
        return match ($name) {
            'like' => ['fas fa-heart', __('Likes')],
            'save' => ['fas fa-bookmark', __('Saves')],
            'follow' => ['fas fa-user-plus', __('Follows')],
            'download' => ['fas fa-download', __('Downloads')],
            default => ['fas fa-share-nodes', __('Shares')],
        };
    }

    public static function measureName(string $measure): string
    {
        return match ($measure) {
            'lcp_ms' => __('Page shows its content'),
            'sound_ms' => __('Sound starts'),
            'ready_ms' => __('Next page opens'),
            'inp_ms' => __('Site answers a tap'),
            'cls' => __('Page jumps while loading'),
            'fcp_ms' => __('Something appears'),
            default => __('Server replies'),
        };
    }

    public static function measured(string $measure, int|float|null $value): string
    {
        if ($measure === 'cls') {
            return $value === null ? '—' : number_format((float) $value, 2);
        }

        return self::seconds($value);
    }

    /**
     * @return array{0: string, 1: string} its icon and its name
     */
    public static function ratingName(?string $rating): array
    {
        return match ($rating) {
            'good' => ['fas fa-circle-check', __('Good')],
            'middling' => ['fas fa-circle-minus', __('Fair')],
            'poor' => ['fas fa-circle-exclamation', __('Poor')],
            default => ['fas fa-circle-question', __('Not measured')],
        };
    }

    /**
     * @param  array{name: string, label: ?string}  $problem
     */
    public static function problemName(array $problem): string
    {
        return match (true) {
            $problem['name'] === 'stall' => __('The sound stopped to load'),
            $problem['name'] === 'page_error' => __('A script on the page broke'),
            $problem['label'] === 'timeout' => __('The sound did not start in 20 seconds'),
            $problem['label'] === 'network' => __('The connection dropped while loading the sound'),
            $problem['label'] === 'decode' => __('The sound file is damaged'),
            default => __('The sound file could not be opened'),
        };
    }

    public static function duration(int $seconds): string
    {
        return match (true) {
            $seconds >= 3600 => __(':h h :m min', ['h' => number_format(intdiv($seconds, 3600)), 'm' => intdiv($seconds % 3600, 60)]),
            $seconds >= 60 => __(':m min', ['m' => intdiv($seconds, 60)]),
            default => __(':s sec', ['s' => $seconds]),
        };
    }

    public static function seconds(int|float|null $milliseconds): string
    {
        return $milliseconds === null ? '—' : __(':s sec', ['s' => number_format($milliseconds / 1000, $milliseconds < 1000 ? 2 : 1)]);
    }

    public static function percent(?int $share): string
    {
        return $share === null ? '—' : $share.'%';
    }

    public function render(): View
    {
        return view('livewire.admin.visits');
    }
}
