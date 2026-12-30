<?php

namespace App\Services;

use App\Models\PageView;
use App\Models\Qari;
use App\Models\Tilawa;
use App\Models\Visit;
use App\Models\VisitEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;

/**
 * Reads the recorded visits of a period, for the whole world or one country.
 *
 * Speeds are given at the 75th percentile, the way Google judges a site: three
 * out of four visitors got this or better.
 */
class VisitStats
{
    /** The speed a visitor feels on a full load; older iPhones only report the second. */
    private const PAGE_SPEED = 'coalesce(lcp_ms, fcp_ms)';

    private function __construct(
        private CarbonImmutable $from,
        private int $days,
        private ?string $country,
        private ?CarbonImmutable $until = null,
    ) {}

    /**
     * The period ending today, today included.
     */
    public static function lastDays(int $days, ?string $country = null): self
    {
        $today = CarbonImmutable::now(config('visits.timezone'))->startOfDay();

        return new self($today->subDays($days - 1), $days, $country ?: null);
    }

    /**
     * The period before this one, cut at the same time of day so an unfinished
     * today is not held against a full day. Null when visits were not recorded
     * yet back then.
     */
    public function previous(): ?self
    {
        return once(function (): ?self {
            $from = $this->from->subDays($this->days);
            $first = Visit::query()->min('day');

            if ($first === null || substr((string) $first, 0, 10) > $from->toDateString()) {
                return null;
            }

            return new self($from, $this->days, $this->country, CarbonImmutable::now()->subDays($this->days));
        });
    }

    public function everywhere(): self
    {
        return $this->country === null ? $this : once(fn (): self => new self($this->from, $this->days, null, $this->until));
    }

    public function country(): ?string
    {
        return $this->country;
    }

    /**
     * Every country ever recorded, by code.
     *
     * @return Collection<int, string>
     */
    public static function knownCountries(): Collection
    {
        return Visit::query()->toBase()->whereNotNull('country')->distinct()->orderBy('country')->pluck('country');
    }

    /**
     * @return array{visits: int, visitors: int, pages: int, listeners: int, listen_seconds: int, active_seconds: int}
     */
    public function totals(): array
    {
        return once(function (): array {
            $row = $this->visits()->toBase()->selectRaw(
                'count(*) as visits, count(distinct visitor) as visitors, sum(pages) as pages,
                 sum(case when listen_seconds > 0 then 1 else 0 end) as listeners,
                 sum(listen_seconds) as listen_seconds, sum(active_seconds) as active_seconds'
            )->first();

            return array_map('intval', (array) $row);
        });
    }

    public function listeningPerListener(): int
    {
        return self::each($this->totals()['listen_seconds'], $this->totals()['listeners']);
    }

    /**
     * Visits by the values of a column, for setting two periods side by side.
     *
     * @param  'country'|'source'  $column
     * @return array<string, int>
     */
    public function counts(string $column): array
    {
        return once(fn (): array => $this->visits()->toBase()
            ->selectRaw("coalesce({$column}, '') as part, count(*) as visits")
            ->groupBy($column)
            ->pluck('visits', 'part')
            ->mapWithKeys(fn (mixed $visits, string $part): array => [trim($part) => (int) $visits])
            ->all());
    }

    /**
     * Visits, and how many of them listened, for each day of the period; for a
     * single day, for each hour of it so far.
     *
     * @return list<array{at: string, visits: int, listened: int}>
     */
    public function trend(): array
    {
        $column = $this->days === 1 ? 'hour' : 'day';

        $rows = $this->visits()->toBase()
            ->selectRaw("{$column} as slot, count(*) as visits, sum(case when listen_seconds > 0 then 1 else 0 end) as listened")
            ->groupBy($column)
            ->get()
            ->keyBy(fn (object $row): string => substr((string) $row->slot, 0, 10));

        $slots = $this->days === 1
            ? collect(range(0, (int) now(config('visits.timezone'))->hour))->mapWithKeys(fn (int $hour) => [(string) $hour => sprintf('%02d:00', $hour)])
            : collect(range(0, $this->days - 1))->mapWithKeys(function (int $offset): array {
                $day = $this->from->addDays($offset);

                return [$day->toDateString() => $day->format('j/n')];
            });

        return $slots->map(fn (string $label, string|int $slot): array => [
            'at' => $label,
            'visits' => (int) ($rows->get($slot)->visits ?? 0),
            'listened' => (int) ($rows->get($slot)->listened ?? 0),
        ])->values()->all();
    }

    /**
     * Each step of a visit seen from both sides: how many visitors took it, and
     * how often the site did its part. Shares are percentages; `typical` is in
     * milliseconds.
     *
     * @return array<string, array{visitors: ?int, count: int, site: ?int, samples: int, typical: ?int}>
     */
    public function mirror(): array
    {
        return once(fn (): array => $this->readMirror());
    }

    private function readMirror(): array
    {
        $visits = $this->visits()->toBase()->selectRaw(
            'count(*) as total,
             sum(case when pages > 1 then 1 else 0 end) as explored,
             sum(case when plays > 0 then 1 else 0 end) as played,
             sum(case when listen_seconds >= ? then 1 else 0 end) as stayed,
             sum(case when is_returning then 1 else 0 end) as came_back',
            [config('visits.engaged_seconds')],
        )->first();

        $searches = $this->events(VisitEvent::SEARCH)->toBase()
            ->selectRaw('count(*) as total, count(distinct visit_id) as visits, sum(case when value > 0 then 1 else 0 end) as found')
            ->first();

        $sound = $this->quickShare($this->events(VisitEvent::PLAY), 'value', 'sound_ms', countMissing: true);
        $load = $this->quickShare($this->pages()->where('soft', false), self::PAGE_SPEED, 'lcp_ms');
        $next = $this->quickShare($this->pages()->where('soft', true), 'ready_ms', 'ready_ms');

        $total = (int) $visits->total;
        $played = (int) $visits->played;
        $cut = $this->visitsWith([VisitEvent::STALL, VisitEvent::AUDIO_ERROR]);
        $troubled = $this->visitsWith([VisitEvent::PAGE_ERROR, VisitEvent::AUDIO_ERROR]);

        $step = fn (int $count, array $site): array => [
            'visitors' => self::share($count, $total),
            'count' => $count,
            ...$site,
        ];
        $clean = fn (int $bad, int $of): array => [
            'site' => self::share(max(0, $of - $bad), $of),
            'samples' => $of,
            'typical' => null,
        ];

        return [
            'arrive' => $step($total, $load),
            'explore' => $step((int) $visits->explored, $next),
            'search' => $step((int) $searches->visits, [
                'site' => self::share((int) $searches->found, (int) $searches->total),
                'samples' => (int) $searches->total,
                'typical' => null,
            ]),
            'play' => $step($played, $sound),
            'listen' => $step((int) $visits->stayed, $clean($cut, $played)),
            'return' => $step((int) $visits->came_back, $clean($troubled, $total)),
        ];
    }

    /**
     * Every country with visits in the period, busiest first. Not narrowed to
     * the chosen country, so countries can be compared.
     *
     * @return Collection<int, array{code: ?string, visits: int, change: ?int, visitors: int, share: int, played: ?int, returning: ?int, listen_seconds: int, average_listen: int, page_ms: ?int, page_samples: int, sound_ms: ?int, sound_samples: int, qari: ?Qari}>
     */
    public function countries(): Collection
    {
        return once(fn (): Collection => $this->everywhere()->readCountries());
    }

    private function readCountries(): Collection
    {
        $world = $this;
        $before = $world->previous()?->counts('country');

        $rows = $world->visits()->toBase()->selectRaw(
            'country, count(*) as visits, count(distinct visitor) as visitors,
             sum(case when plays > 0 then 1 else 0 end) as played,
             sum(case when is_returning then 1 else 0 end) as came_back,
             sum(case when listen_seconds > 0 then 1 else 0 end) as listeners,
             sum(listen_seconds) as listen_seconds'
        )->groupBy('country')->orderByDesc('visits')->orderBy('country')->get();

        $total = (int) $rows->sum('visits');
        $pageSpeeds = $world->typicalBy($world->pages()->where('soft', false), self::PAGE_SPEED, 'country');
        $soundSpeeds = $world->typicalBy($world->events(VisitEvent::PLAY), 'value', 'country');
        $qaris = $world->favouriteQaris();

        return $rows->map(fn (object $row): array => [
            'code' => $row->country,
            'visits' => (int) $row->visits,
            'change' => self::change((int) $row->visits, $before[$row->country ?? ''] ?? null),
            'visitors' => (int) $row->visitors,
            'share' => self::share((int) $row->visits, $total),
            'played' => self::share((int) $row->played, (int) $row->visits),
            'returning' => self::share((int) $row->came_back, (int) $row->visits),
            'listen_seconds' => (int) $row->listen_seconds,
            'average_listen' => self::each((int) $row->listen_seconds, (int) $row->listeners),
            'page_ms' => $pageSpeeds[$row->country ?? '']['ms'] ?? null,
            'page_samples' => $pageSpeeds[$row->country ?? '']['samples'] ?? 0,
            'sound_ms' => $soundSpeeds[$row->country ?? '']['ms'] ?? null,
            'sound_samples' => $soundSpeeds[$row->country ?? '']['samples'] ?? 0,
            'qari' => $qaris->get($row->country ?? ''),
        ]);
    }

    /**
     * How the visits of each country ran over the period, in at most about
     * fifteen equal stretches.
     *
     * @return array<string, list<int>> keyed by country code
     */
    public function countryTrends(): array
    {
        $hourly = $this->days === 1;
        $column = $hourly ? 'hour' : 'day';
        $stretch = (int) ceil($this->days / 15);
        $slots = $hourly ? (int) now(config('visits.timezone'))->hour + 1 : (int) ceil($this->days / $stretch);
        $first = CarbonImmutable::parse($this->from->toDateString(), 'UTC'); // free of clock changes
        $trends = [];

        $rows = $this->everywhere()->visits()->toBase()
            ->selectRaw("country, {$column} as slot, count(*) as visits")
            ->groupBy('country', $column)
            ->get();

        foreach ($rows as $row) {
            // Counted back from today, so the last stretch is always a full one.
            $slot = $hourly
                ? (int) $row->slot
                : $slots - 1 - intdiv($this->days - 1 - (int) $first->diffInDays(CarbonImmutable::parse(substr((string) $row->slot, 0, 10), 'UTC')), $stretch);

            $trends[$row->country ?? ''] ??= array_fill(0, $slots, 0);

            if (isset($trends[$row->country ?? ''][$slot])) {
                $trends[$row->country ?? ''][$slot] += (int) $row->visits;
            }
        }

        return $trends;
    }

    /**
     * @return Collection<int, array{tilawa: Tilawa, seconds: int, visits: int}>
     */
    public function topRecitations(int $limit = 8): Collection
    {
        $rows = $this->events(VisitEvent::LISTEN)->toBase()
            ->whereNotNull('tilawa_id')
            ->selectRaw('tilawa_id, sum(value) as seconds, count(distinct visit_id) as visits')
            ->groupBy('tilawa_id')
            ->orderByDesc('seconds')
            ->orderBy('tilawa_id')
            ->limit($limit)
            ->get();

        $tilawat = Tilawa::query()->with('qari')->whereKey($rows->pluck('tilawa_id'))->get()->keyBy('id');

        return $rows->filter(fn (object $row): bool => $tilawat->has($row->tilawa_id))
            ->map(fn (object $row): array => [
                'tilawa' => $tilawat->get($row->tilawa_id),
                'seconds' => (int) $row->seconds,
                'visits' => (int) $row->visits,
            ])->values();
    }

    /**
     * @return Collection<int, array{qari: Qari, seconds: int, visits: int}>
     */
    public function topQaris(int $limit = 8): Collection
    {
        $rows = $this->events(VisitEvent::LISTEN)->toBase()
            ->join('tilawat', 'tilawat.id', '=', 'visit_events.tilawa_id')
            ->selectRaw('tilawat.qari_id, sum(visit_events.value) as seconds, count(distinct visit_events.visit_id) as visits')
            ->groupBy('tilawat.qari_id')
            ->orderByDesc('seconds')
            ->orderBy('tilawat.qari_id')
            ->limit($limit)
            ->get();

        $qaris = Qari::query()->whereKey($rows->pluck('qari_id'))->get()->keyBy('id');

        return $rows->filter(fn (object $row): bool => $qaris->has($row->qari_id))
            ->map(fn (object $row): array => [
                'qari' => $qaris->get($row->qari_id),
                'seconds' => (int) $row->seconds,
                'visits' => (int) $row->visits,
            ])->values();
    }

    public function radioSeconds(): int
    {
        return (int) $this->events(VisitEvent::LISTEN)->where('label', VisitEvent::RADIO)->sum('value');
    }

    /**
     * Visits by where they came from, and what became of them.
     *
     * @return Collection<int, array{source: string, visits: int, change: ?int, played: ?int, returning: ?int, left: ?int, average_listen: int}>
     */
    public function sources(int $limit = 12): Collection
    {
        $before = $this->previous()?->counts('source');

        return $this->arrivals('source')->limit($limit)->get()->map(fn (object $row): array => [
            'source' => $row->source,
            'change' => self::change((int) $row->visits, $before[$row->source] ?? null),
            ...self::arrival($row),
        ]);
    }

    /**
     * Visits brought by links that carry the name of a campaign.
     *
     * @return Collection<int, array{campaign: string, source: string, visits: int, played: ?int, returning: ?int, left: ?int, average_listen: int}>
     */
    public function campaigns(int $limit = 8): Collection
    {
        return $this->arrivals('campaign', 'source')->whereNotNull('campaign')->limit($limit)->get()->map(fn (object $row): array => [
            'campaign' => $row->campaign,
            'source' => $row->source,
            ...self::arrival($row),
        ]);
    }

    /**
     * The pages visits begin on.
     *
     * @return Collection<int, array{path: string, visits: int, played: ?int, returning: ?int, left: ?int, average_listen: int}>
     */
    public function landings(int $limit = 8): Collection
    {
        return $this->arrivals('landing_path')->limit($limit)->get()->map(fn (object $row): array => [
            'path' => $row->landing_path,
            ...self::arrival($row),
        ]);
    }

    /**
     * Visits grouped by how they arrived. One that opened a single page and
     * heard nothing on it left right away.
     */
    private function arrivals(string ...$columns): QueryBuilder
    {
        return $this->visits()->toBase()
            ->selectRaw(implode(', ', $columns).', count(*) as visits,
                sum(case when plays > 0 then 1 else 0 end) as played,
                sum(case when is_returning then 1 else 0 end) as came_back,
                sum(case when pages <= 1 and plays = 0 and listen_seconds = 0 then 1 else 0 end) as gone,
                sum(case when listen_seconds > 0 then 1 else 0 end) as listeners,
                sum(listen_seconds) as listen_seconds')
            ->groupBy(...$columns)
            ->orderByDesc('visits')
            ->orderBy($columns[0]);
    }

    /**
     * @return array{visits: int, played: ?int, returning: ?int, left: ?int, average_listen: int}
     */
    private static function arrival(object $row): array
    {
        $visits = (int) $row->visits;

        return [
            'visits' => $visits,
            'played' => self::share((int) $row->played, $visits),
            'returning' => self::share((int) $row->came_back, $visits),
            'left' => self::share((int) $row->gone, $visits),
            'average_listen' => self::each((int) $row->listen_seconds, (int) $row->listeners),
        ];
    }

    /**
     * Visits by the values of a column (device, os, browser), biggest first.
     *
     * @return Collection<string, int>
     */
    public function split(string $column): Collection
    {
        abort_unless(in_array($column, ['device', 'os', 'browser'], true), 400);

        return $this->visits()->toBase()
            ->selectRaw("coalesce({$column}, '') as part, count(*) as visits")
            ->groupBy($column)
            ->orderByDesc('visits')
            ->orderBy('part')
            ->pluck('visits', 'part')
            ->map(fn (mixed $visits): int => (int) $visits);
    }

    /**
     * Visits started in each hour of the visitor's own day.
     *
     * @return array<int, int>
     */
    public function hours(): array
    {
        $rows = $this->visits()->toBase()
            ->whereNotNull('local_hour')
            ->selectRaw('local_hour, count(*) as visits')
            ->groupBy('local_hour')
            ->pluck('visits', 'local_hour');

        return array_map(fn (int $hour): int => (int) ($rows[$hour] ?? 0), range(0, 23));
    }

    /**
     * Visits started in each hour of each weekday, both on the visitor's own
     * calendar. A day is stored as it was in our timezone; an hour that is far
     * from ours means the visitor's date was the one before or after.
     *
     * @return array<int, array<int, int>> by weekday, Sunday being 0, then hour
     */
    public function week(): array
    {
        $week = array_fill(0, 7, array_fill(0, 24, 0));

        $rows = $this->visits()->toBase()
            ->whereNotNull('local_hour')
            ->selectRaw('day, hour, local_hour, count(*) as visits')
            ->groupBy('day', 'hour', 'local_hour')
            ->get();

        foreach ($rows as $row) {
            $ahead = (int) $row->local_hour - (int) $row->hour;
            $shift = match (true) {
                $ahead > 12 => -1,
                $ahead < -12 => 1,
                default => 0,
            };
            $weekday = CarbonImmutable::parse(substr((string) $row->day, 0, 10))->addDays($shift)->dayOfWeek;
            $week[$weekday][(int) $row->local_hour] += (int) $row->visits;
        }

        return $week;
    }

    /**
     * What was searched for, and whether the site had it.
     *
     * @return Collection<int, array{words: string, times: int, found: bool}>
     */
    public function searches(int $limit = 12): Collection
    {
        return $this->events(VisitEvent::SEARCH)->toBase()
            ->whereNotNull('label')
            ->selectRaw('lower(label) as words, count(*) as times, max(value) as found')
            ->groupByRaw('lower(label)')
            ->orderByDesc('times')
            ->orderBy('words')
            ->limit($limit)
            ->get()
            ->map(fn (object $row): array => [
                'words' => $row->words,
                'times' => (int) $row->times,
                'found' => (int) $row->found > 0,
            ]);
    }

    /**
     * How often each lasting action was taken, every action listed.
     *
     * @return array<string, int>
     */
    public function actions(): array
    {
        $counts = $this->events(...VisitEvent::ACTIONS)->toBase()
            ->selectRaw('name, count(*) as times')
            ->groupBy('name')
            ->pluck('times', 'name');

        return collect(VisitEvent::ACTIONS)->mapWithKeys(fn (string $name): array => [$name => (int) ($counts[$name] ?? 0)])->all();
    }

    /**
     * @return Collection<int, array{path: string, views: int, seconds: int}>
     */
    public function topPages(int $limit = 10): Collection
    {
        return $this->pages()->toBase()
            ->selectRaw('path, count(*) as views, avg(active_seconds) as seconds')
            ->groupBy('path')
            ->orderByDesc('views')
            ->orderBy('path')
            ->limit($limit)
            ->get()
            ->map(fn (object $row): array => [
                'path' => $row->path,
                'views' => (int) $row->views,
                'seconds' => (int) round((float) $row->seconds),
            ]);
    }

    /**
     * Each measure of speed: what three out of four visitors got, and how the
     * measurements split between good, middling and poor.
     *
     * @return array<string, array{typical: ?float, samples: int, good: ?int, middling: ?int, poor: ?int, rating: ?string}>
     */
    public function speed(): array
    {
        $loads = $this->pages()->where('soft', false);

        $measures = [
            'lcp_ms' => [$loads, 'lcp_ms'],
            'sound_ms' => [$this->events(VisitEvent::PLAY), 'value'],
            'ready_ms' => [$this->pages()->where('soft', true), 'ready_ms'],
            'inp_ms' => [$this->pages(), 'inp_ms'],
            'cls' => [$loads, 'cls'],
            'fcp_ms' => [$loads, 'fcp_ms'],
            'ttfb_ms' => [$loads, 'ttfb_ms'],
        ];

        return collect($measures)->map(function (array $measure, string $name): array {
            [$query, $column] = $measure;
            [$good, $poor] = config("visits.limits.{$name}");

            $row = (clone $query)->toBase()->whereNotNull($column)->selectRaw(
                "count(*) as samples, sum(case when {$column} <= ? then 1 else 0 end) as good, sum(case when {$column} > ? then 1 else 0 end) as poor",
                [$good, $poor],
            )->first();

            $samples = (int) $row->samples;
            $typical = $this->typicalBy($query, $column)['']['ms'] ?? null;
            $goodShare = self::share((int) $row->good, $samples);
            $poorShare = self::share((int) $row->poor, $samples);

            return [
                'typical' => $typical,
                'samples' => $samples,
                'good' => $goodShare,
                'middling' => $samples > 0 ? max(0, 100 - $goodShare - $poorShare) : null,
                'poor' => $poorShare,
                'rating' => self::rate($name, $typical),
            ];
        })->all();
    }

    /**
     * How long a page and a sound took on each day of the period, in
     * milliseconds. Days without a measurement hold null.
     *
     * @return list<array{at: string, page: ?int, sound: ?int}>
     */
    public function speedTrend(): array
    {
        $pages = $this->typicalBy($this->pages()->where('soft', false), self::PAGE_SPEED, 'cast(day as varchar(10))');
        $sounds = $this->typicalBy($this->events(VisitEvent::PLAY), 'value', 'cast(day as varchar(10))');

        return collect(range(0, $this->days - 1))->map(function (int $offset) use ($pages, $sounds): array {
            $day = $this->from->addDays($offset);

            return [
                'at' => $day->format('j/n'),
                'page' => $pages[$day->toDateString()]['ms'] ?? null,
                'sound' => $sounds[$day->toDateString()]['ms'] ?? null,
            ];
        })->all();
    }

    /**
     * The pages that take longest to come up on a full load. One slow phone
     * does not make a page slow, so it takes a few measurements to be listed.
     *
     * @return Collection<int, array{path: string, ms: int, samples: int}>
     */
    public function slowPages(int $limit = 8): Collection
    {
        return collect($this->typicalBy($this->pages()->where('soft', false), self::PAGE_SPEED, 'path'))
            ->filter(fn (array $row): bool => $row['samples'] >= 3)
            ->map(fn (array $row, string $path): array => ['path' => $path, ...$row])
            ->sortByDesc('ms')
            ->take($limit)
            ->values();
    }

    /**
     * How fast a full load is on each kind of device.
     *
     * @return array<string, array{ms: int, samples: int}>
     */
    public function deviceSpeeds(): array
    {
        return $this->typicalBy($this->pages()->where('soft', false), self::PAGE_SPEED, 'device');
    }

    /**
     * What went wrong, most widespread first.
     *
     * @return Collection<int, array{name: string, label: ?string, path: ?string, tilawa: ?Tilawa, times: int, visits: int, last: CarbonImmutable}>
     */
    public function problems(int $limit = 12): Collection
    {
        $rows = $this->events(...VisitEvent::PROBLEMS)->toBase()
            ->selectRaw('name, label, tilawa_id, max(path) as path, count(*) as times, count(distinct visit_id) as visits, max(happened_at) as last')
            ->groupBy('name', 'label', 'tilawa_id')
            ->orderByDesc('visits')
            ->orderByDesc('times')
            ->orderByDesc('last')
            ->limit($limit)
            ->get();

        $tilawat = Tilawa::query()->with('qari')->whereKey($rows->pluck('tilawa_id')->filter())->get()->keyBy('id');

        return $rows->map(fn (object $row): array => [
            'name' => $row->name,
            'label' => $row->label,
            'path' => $row->path,
            'tilawa' => $tilawat->get($row->tilawa_id),
            'times' => (int) $row->times,
            'visits' => (int) $row->visits,
            'last' => CarbonImmutable::parse($row->last),
        ]);
    }

    /**
     * Who is on the site at this moment, by country.
     *
     * @return Collection<int, array{code: ?string, visits: int}>
     */
    public static function live(): Collection
    {
        return Visit::query()->live()->toBase()
            ->selectRaw('country, count(*) as visits')
            ->groupBy('country')
            ->orderByDesc('visits')
            ->orderBy('country')
            ->get()
            ->map(fn (object $row): array => ['code' => $row->country, 'visits' => (int) $row->visits]);
    }

    /**
     * @return 'good'|'middling'|'poor'|null
     */
    public static function rate(string $measure, int|float|null $value): ?string
    {
        if ($value === null) {
            return null;
        }

        [$good, $poor] = config("visits.limits.{$measure}");

        return match (true) {
            $value <= $good => 'good',
            $value <= $poor => 'middling',
            default => 'poor',
        };
    }

    /**
     * The change since the period before in percent; null without one.
     */
    public static function change(int $new, ?int $old): ?int
    {
        return $old ? (int) round(($new - $old) / $old * 100) : null;
    }

    private static function share(int $part, int $whole): ?int
    {
        return $whole > 0 ? (int) round(min($part, $whole) / $whole * 100) : null;
    }

    private static function each(int $amount, int $among): int
    {
        return $among > 0 ? (int) round($amount / $among) : 0;
    }

    /**
     * How often a timing stayed within its good limit.
     *
     * @param  bool  $countMissing  whether a missing timing means it never happened, which is a miss
     * @return array{site: ?int, samples: int, typical: ?int}
     */
    private function quickShare(Builder $query, string $expression, string $limit, bool $countMissing = false): array
    {
        $row = (clone $query)->toBase()
            ->when(! $countMissing, fn ($rows) => $rows->whereRaw("{$expression} is not null"))
            ->selectRaw("count(*) as samples, sum(case when {$expression} <= ? then 1 else 0 end) as quick", [config("visits.limits.{$limit}")[0]])
            ->first();

        return [
            'site' => self::share((int) $row->quick, (int) $row->samples),
            'samples' => (int) $row->samples,
            'typical' => $this->typicalBy($query, $expression)['']['ms'] ?? null,
        ];
    }

    /**
     * The 75th percentile of a timing, for each value of a column or, without
     * one, for all rows under an empty key.
     *
     * @return array<string, array{ms: int|float, samples: int}>
     */
    private function typicalBy(Builder $query, string $expression, ?string $column = null): array
    {
        $part = $column === null ? "''" : "coalesce({$column}, '')";
        $partition = $column === null ? '' : "partition by {$part}";

        $ranked = (clone $query)->toBase()
            ->whereRaw("{$expression} is not null")
            ->selectRaw("{$part} as part, {$expression} as amount,
                row_number() over ({$partition} order by {$expression}) as place,
                count(*) over ({$partition}) as samples");

        return $query->getModel()->newQuery()->toBase()
            ->fromSub($ranked, 'ranked')
            ->whereRaw('place >= samples * 0.75')
            ->selectRaw('part, min(amount) as amount, max(samples) as samples')
            ->groupBy('part')
            ->get()
            ->mapWithKeys(fn (object $row): array => [trim((string) $row->part) => ['ms' => $row->amount + 0, 'samples' => (int) $row->samples]])
            ->all();
    }

    /**
     * The reciter each country listened to longest, keyed by country code.
     *
     * @return Collection<string, Qari>
     */
    private function favouriteQaris(): Collection
    {
        $rows = $this->events(VisitEvent::LISTEN)->toBase()
            ->join('tilawat', 'tilawat.id', '=', 'visit_events.tilawa_id')
            ->selectRaw('visit_events.country, tilawat.qari_id, sum(visit_events.value) as seconds')
            ->groupBy('visit_events.country', 'tilawat.qari_id')
            ->orderByDesc('seconds')
            ->orderBy('tilawat.qari_id')
            ->get()
            ->unique('country');

        $qaris = Qari::query()->whereKey($rows->pluck('qari_id')->unique())->get()->keyBy('id');

        return $rows->mapWithKeys(fn (object $row): array => [$row->country ?? '' => $qaris->get($row->qari_id)])->filter();
    }

    /**
     * @param  list<string>  $events
     */
    private function visitsWith(array $events): int
    {
        return $this->events(...$events)->toBase()->distinct()->count('visit_id');
    }

    private function visits(): Builder
    {
        return $this->within(Visit::query())
            ->when($this->until, fn (Builder $query) => $query->where('started_at', '<=', $this->until));
    }

    private function pages(): Builder
    {
        return $this->within(PageView::query());
    }

    private function events(string ...$names): Builder
    {
        return $this->within(VisitEvent::query())->whereIn('visit_events.name', $names);
    }

    private function within(Builder $query): Builder
    {
        $table = $query->getModel()->getTable();

        return $query
            ->whereBetween("{$table}.day", [$this->from->toDateString(), $this->from->addDays($this->days - 1)->toDateString()])
            ->when($this->country, fn (Builder $rows) => $rows->where("{$table}.country", $this->country));
    }
}
