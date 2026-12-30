<?php

namespace App\Services;

use App\Support\Country;
use App\Support\PageTitles;
use App\Support\VisitSource;
use App\Support\VisitText;

/**
 * Reads the statistics of a period and says what stands out in them: what
 * grew, what holds visitors back, and where to look. Nothing is said about a
 * number that stands on only a few visits.
 */
class VisitInsights
{
    /** Changes smaller than this, in percent, are ordinary ups and downs. */
    private const NOTABLE_CHANGE = 15;

    /** A share this many points from the usual one is a difference. */
    private const NOTABLE_GAP = 10;

    /** This many times as slow as everywhere else is slow for a country. */
    private const NOTABLE_WAIT = 1.3;

    /** So that what goes well is not crowded out. */
    private const MOST_PROBLEMS = 4;

    private int $enough;

    private function __construct(private VisitStats $stats)
    {
        $this->enough = (int) config('visits.enough_samples');
    }

    /**
     * The findings, most urgent first.
     *
     * @return list<array{tone: 'good'|'bad'|'info', icon: string, text: string, link: ?string}>
     */
    public static function of(VisitStats $stats, int $limit = 6): array
    {
        $reader = new self($stats);

        $findings = array_filter([
            $reader->traffic(),
            $reader->problem(),
            $reader->missingSearches(),
            ...$reader->slowCountries(),
            $reader->emptyLanding(),
            $reader->quietSource(),
            $reader->fallingCountry(),
            $reader->growingCountry(),
            $reader->bestSource(),
            $reader->favourite(),
            $reader->busiestHour(),
        ]);

        $problems = 0;

        return collect($findings)
            ->filter(function (array $finding) use (&$problems): bool {
                return $finding['tone'] !== 'bad' || ++$problems <= self::MOST_PROBLEMS;
            })
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * What sets a country apart from the rest, in a word or two each.
     *
     * @param  array<string, mixed>  $row  one of VisitStats::countries()
     * @return list<array{tone: 'good'|'bad', text: string}>
     */
    public static function marks(array $row, VisitStats $stats): array
    {
        $enough = (int) config('visits.enough_samples');

        if ($row['visits'] < $enough) {
            return [];
        }

        $world = $stats->everywhere();
        $steps = $world->mirror();
        $listening = $world->listeningPerListener();
        $slow = fn (string $measure, ?int $ms, int $samples, ?int $usual): bool => $samples >= $enough
            && VisitStats::rate($measure, $ms) !== 'good'
            && $ms > (int) $usual * self::NOTABLE_WAIT;

        return collect([
            [$slow('lcp_ms', $row['page_ms'], $row['page_samples'], $steps['arrive']['typical']), 'bad', __('Slow pages')],
            [$slow('sound_ms', $row['sound_ms'], $row['sound_samples'], $steps['play']['typical']), 'bad', __('Slow sound')],
            [($row['change'] ?? 0) <= -self::NOTABLE_CHANGE, 'bad', __('Fewer visits')],
            [$row['played'] <= $steps['play']['visitors'] - self::NOTABLE_GAP, 'bad', __('Fewer plays')],
            [($row['change'] ?? 0) >= self::NOTABLE_CHANGE * 2, 'good', __('Growing')],
            [$listening > 0 && $row['average_listen'] >= $listening * 1.25, 'good', __('Listen longer')],
            [$row['returning'] >= $steps['return']['visitors'] + self::NOTABLE_GAP, 'good', __('Come back more')],
            [$row['played'] >= $steps['play']['visitors'] + self::NOTABLE_GAP, 'good', __('More plays')],
        ])
            ->filter(fn (array $mark): bool => $mark[0])
            ->take(2)
            ->map(fn (array $mark): array => ['tone' => $mark[1], 'text' => $mark[2]])
            ->values()
            ->all();
    }

    private function traffic(): ?array
    {
        $before = $this->stats->previous()?->totals()['visits'] ?? 0;
        $change = VisitStats::change($this->stats->totals()['visits'], $before);

        if ($before < $this->enough || abs((int) $change) < self::NOTABLE_CHANGE) {
            return null;
        }

        return $change > 0
            ? $this->finding('good', 'fas fa-arrow-trend-up', __('Visits rose by :share% on the period before.', ['share' => $change]))
            : $this->finding('bad', 'fas fa-arrow-trend-down', __('Visits fell by :share% on the period before.', ['share' => abs($change)]));
    }

    private function problem(): ?array
    {
        $worst = $this->stats->problems(1)->first();

        if ($worst === null || $worst['visits'] < 3) {
            return null;
        }

        return $this->finding('bad', 'fas fa-triangle-exclamation', __(':problem, in :share% of visits.', [
            'problem' => VisitText::problemName($worst),
            'share' => max(1, (int) round($worst['visits'] / max(1, $this->stats->totals()['visits']) * 100)),
        ]), 'admin.visits.speed');
    }

    private function missingSearches(): ?array
    {
        $missing = $this->stats->searches(50)->where('found', false);

        if ($missing->sum('times') < 3) {
            return null;
        }

        return $this->finding('bad', 'fas fa-magnifying-glass', __('Searched for and not found: :words.', [
            'words' => $missing->take(3)->pluck('words')->map(fn (string $words): string => self::apart('«'.$words.'»'))->implode(__(', ')),
        ]), 'admin.visits.listening');
    }

    /**
     * The country that waits longest in all, for its pages and for the sound:
     * many visitors waiting a little weigh more than one waiting long.
     *
     * @return list<?array>
     */
    private function slowCountries(): array
    {
        $steps = $this->stats->everywhere()->mirror();
        $chosen = $this->stats->country();

        $slowest = function (string $measure, string $ms, string $samples, ?int $usual) use ($chosen): ?array {
            [$good] = config("visits.limits.{$measure}");

            return $this->stats->countries()
                ->filter(fn (array $row): bool => $row['code'] !== null
                    && ($chosen === null || $row['code'] === $chosen)
                    && $row[$samples] >= $this->enough
                    && $row[$ms] > $good
                    && $row[$ms] > (int) $usual * self::NOTABLE_WAIT)
                ->sortByDesc(fn (array $row): int => $row['visits'] * ($row[$ms] - $good))
                ->first();
        };

        $pages = $slowest('lcp_ms', 'page_ms', 'page_samples', $steps['arrive']['typical']);
        $sound = $slowest('sound_ms', 'sound_ms', 'sound_samples', $steps['play']['typical']);

        return [
            $pages ? $this->finding('bad', 'fas fa-hourglass-half', __('Pages open in :time in :country, against :usual everywhere.', [
                'time' => VisitText::seconds($pages['page_ms']),
                'country' => Country::name($pages['code']),
                'usual' => VisitText::seconds($steps['arrive']['typical']),
            ]), 'admin.visits.speed', $pages['code']) : null,
            $sound ? $this->finding('bad', 'fas fa-volume-low', __('Sound starts in :time in :country, against :usual everywhere.', [
                'time' => VisitText::seconds($sound['sound_ms']),
                'country' => Country::name($sound['code']),
                'usual' => VisitText::seconds($steps['play']['typical']),
            ]), 'admin.visits.speed', $sound['code']) : null,
        ];
    }

    private function emptyLanding(): ?array
    {
        $worst = $this->stats->landings(20)
            ->filter(fn (array $row): bool => $row['visits'] >= $this->enough && $row['left'] >= 60)
            ->sortByDesc(fn (array $row): int => $row['visits'] * $row['left'])
            ->first();

        return $worst === null ? null : $this->finding('bad', 'fas fa-person-walking-arrow-right', __(':share% leave right after opening «:page».', [
            'share' => $worst['left'],
            'page' => self::apart(PageTitles::for([$worst['path']])[$worst['path']]),
        ]), 'admin.visits.sources');
    }

    private function bestSource(): ?array
    {
        return $this->source(__('Visitors from :source listen most: :share% pressed play, against :usual% overall.'), 'good', 1);
    }

    private function quietSource(): ?array
    {
        return $this->source(__('Visitors from :source listen least: :share% pressed play, against :usual% overall.'), 'bad', -1);
    }

    /**
     * @param  1|-1  $side  above or below the usual share
     */
    private function source(string $words, string $tone, int $side): ?array
    {
        $usual = (int) $this->stats->mirror()['play']['visitors'];

        $found = $this->stats->sources()
            ->filter(fn (array $row): bool => $row['visits'] >= $this->enough && ($row['played'] - $usual) * $side >= self::NOTABLE_GAP)
            ->sortByDesc(fn (array $row): int => $row['played'] * $side)
            ->first();

        return $found === null ? null : $this->finding($tone, VisitSource::icon($found['source']), strtr($words, [
            ':source' => VisitSource::label($found['source']),
            ':share' => (string) $found['played'],
            ':usual' => (string) $usual,
        ]), 'admin.visits.sources');
    }

    private function growingCountry(): ?array
    {
        return $this->country(__('Visits from :country rose by :share%.'), 'good', 'fas fa-earth-africa', 1);
    }

    private function fallingCountry(): ?array
    {
        return $this->country(__('Visits from :country fell by :share%.'), 'bad', 'fas fa-earth-africa', -1);
    }

    /**
     * The country whose visits moved most, up or down, by number of visits.
     */
    private function country(string $words, string $tone, string $icon, int $side): ?array
    {
        if ($this->stats->country() !== null) {
            return null;
        }

        $before = $this->stats->previous()?->counts('country') ?? [];

        $found = $this->stats->countries()
            ->filter(fn (array $row): bool => $row['code'] !== null
                && ($before[$row['code']] ?? 0) >= $this->enough
                && $row['change'] * $side >= self::NOTABLE_CHANGE)
            ->sortByDesc(fn (array $row): int => ($row['visits'] - $before[$row['code']]) * $side)
            ->first();

        return $found === null ? null : $this->finding($tone, $icon, strtr($words, [
            ':country' => Country::name($found['code']),
            ':share' => (string) abs($found['change']),
        ]), 'admin.visits.countries', $found['code']);
    }

    /**
     * The reciter a country prefers, when the rest of the world prefers another.
     */
    private function favourite(): ?array
    {
        if ($this->stats->country() === null) {
            return null;
        }

        $here = $this->stats->topQaris(1)->first();
        $world = $this->stats->everywhere()->topQaris(1)->first();

        if ($here === null || $here['visits'] < 3 || $here['qari']->is($world['qari'])) {
            return null;
        }

        return $this->finding('info', 'fas fa-microphone-lines', __('They listen most to :here, while everyone listens most to :world.', [
            'here' => $here['qari']->name,
            'world' => $world['qari']->name,
        ]), 'admin.visits.listening');
    }

    private function busiestHour(): ?array
    {
        $hours = $this->stats->hours();

        if (array_sum($hours) < $this->enough * 3) {
            return null;
        }

        return $this->finding('info', 'fas fa-clock', __('Most visits begin around :hour by their own clock.', [
            'hour' => sprintf('%02d:00', array_search(max($hours), $hours, true)),
        ]), 'admin.visits.listening');
    }

    /**
     * Keeps words of the other writing direction from reordering the sentence.
     */
    private static function apart(string $words): string
    {
        return "\u{2068}{$words}\u{2069}";
    }

    /**
     * @return array{tone: string, icon: string, text: string, link: ?string}
     */
    private function finding(string $tone, string $icon, string $text, ?string $route = null, ?string $country = null): array
    {
        return [
            'tone' => $tone,
            'icon' => $icon,
            'text' => $text,
            'link' => $route ? route($route, array_filter(['country' => $country])) : null,
        ];
    }
}
