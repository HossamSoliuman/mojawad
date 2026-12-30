<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Puts the visit statistics into words and figures for the admin pages.
 */
class VisitText
{
    public static function sectionName(string $section): string
    {
        return match ($section) {
            'countries' => __('Countries'),
            'sources' => __('Where they come from'),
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

    /**
     * @param  int  $weekday  0 for Sunday
     */
    public static function weekday(int $weekday): string
    {
        return CarbonImmutable::now()->startOfWeek(CarbonImmutable::SUNDAY)->addDays($weekday)->locale(app()->getLocale())->translatedFormat('l');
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

    /**
     * A campaign as it is named in the links the site itself publishes.
     */
    public static function campaignName(string $campaign): string
    {
        return match ($campaign) {
            'text-post' => __('Text posts'),
            'short-video' => __('Shorts'),
            default => $campaign,
        };
    }

    /**
     * The points of a small line, for a 100 by 24 drawing.
     *
     * @param  list<int>  $values
     */
    public static function sparkline(array $values): string
    {
        $top = max(1, max($values ?: [0]));
        $step = 100 / max(1, count($values) - 1);

        return collect($values)
            ->map(fn (int $value, int $i): string => round($i * $step, 1).','.round(22 - $value / $top * 20, 1))
            ->implode(' ');
    }
}
