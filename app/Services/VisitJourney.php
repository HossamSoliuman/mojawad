<?php

namespace App\Services;

use App\Models\PageView;
use App\Models\Visit;
use App\Models\VisitEvent;
use App\Support\PageTitles;
use App\Support\VisitText;
use Illuminate\Support\Collection;

/**
 * One visit told step by step from both sides: what the visitor did, and how
 * the site answered.
 */
class VisitJourney
{
    /** Long visits are cut here; the page would only become a wall. */
    private const MAX_PAGES = 60;

    /**
     * @return list<array{key: string, icon: string, did: ?string, detail: ?string, answer: ?string, rating: ?string}>
     */
    public static function of(Visit $visit): array
    {
        $pages = $visit->pageViews()->orderBy('id')->limit(self::MAX_PAGES)->get();
        $events = $visit->events()->with('tilawa')->orderBy('id')->get();
        $titles = PageTitles::for($pages->pluck('path'));

        $heard = $events->where('name', VisitEvent::LISTEN)->keyBy(fn (VisitEvent $event): string => self::track($event));
        $steps = $events->where('name', '!=', VisitEvent::LISTEN)->groupBy(fn (VisitEvent $event): int => self::pageOf($event, $pages));

        $told = [];
        $rows = [];

        foreach ($pages as $page) {
            $rows[] = self::opened($page, $titles[$page->path]);

            foreach ($steps->get($page->id, []) as $event) {
                $listening = $event->name === VisitEvent::PLAY && ! isset($told[self::track($event)]) ? $heard->get(self::track($event)) : null;

                if ($listening !== null) {
                    $told[self::track($event)] = true;
                }

                $rows[] = self::happened($event, (int) $listening?->value);
            }
        }

        // Carried on listening from an earlier visit, without pressing play in this one.
        foreach ($heard->diffKeys($told) as $listening) {
            $rows[] = self::row('listen-'.$listening->id, 'fas fa-headphones', __('Listened to :name', ['name' => self::name($listening)]), VisitText::duration((int) $listening->value));
        }

        return $rows;
    }

    private static function opened(PageView $page, string $title): array
    {
        $waited = $page->soft ? $page->ready_ms : ($page->lcp_ms ?? $page->fcp_ms);

        return self::row(
            'page-'.$page->id,
            'fas fa-file-lines',
            __('Opened :page', ['page' => $title]),
            $page->active_seconds > 0 ? __('stayed :time', ['time' => VisitText::duration((int) $page->active_seconds)]) : null,
            $waited === null ? null : __('Opened in :time', ['time' => VisitText::seconds((int) $waited)]),
            VisitStats::rate($page->soft ? 'ready_ms' : 'lcp_ms', $waited),
        );
    }

    private static function happened(VisitEvent $event, int $heard): array
    {
        $key = 'event-'.$event->id;

        return match (true) {
            $event->name === VisitEvent::PLAY => self::row(
                $key,
                'fas fa-play',
                __('Played :name', ['name' => self::name($event)]),
                $heard > 0 ? __('listened :time', ['time' => VisitText::duration($heard)]) : null,
                $event->value === null ? __('The sound never came') : __('Sound in :time', ['time' => VisitText::seconds((int) $event->value)]),
                $event->value === null ? 'poor' : VisitStats::rate('sound_ms', $event->value),
            ),
            $event->name === VisitEvent::SEARCH => self::row(
                $key,
                'fas fa-magnifying-glass',
                __('Searched for «:words»', ['words' => $event->label]),
                null,
                $event->value > 0 ? __('Results: :count', ['count' => number_format($event->value)]) : __('Nothing found'),
                $event->value > 0 ? 'good' : 'poor',
            ),
            $event->name === VisitEvent::STALL => self::row(
                $key,
                'fas fa-pause',
                null,
                null,
                __('The sound stopped for :time to load', ['time' => VisitText::seconds((int) $event->value)]),
                'middling',
            ),
            in_array($event->name, VisitEvent::PROBLEMS, true) => self::row(
                $key,
                'fas fa-triangle-exclamation',
                null,
                null,
                VisitText::problemName(['name' => $event->name, 'label' => $event->label]),
                'poor',
            ),
            default => self::row($key, VisitText::action($event->name)[0], match ($event->name) {
                'like' => __('Liked :name', ['name' => self::name($event)]),
                'save' => __('Saved :name', ['name' => self::name($event)]),
                'download' => __('Downloaded :name', ['name' => self::name($event)]),
                'follow' => __('Followed a reciter'),
                default => __('Shared a link'),
            }),
        };
    }

    /**
     * The page view an event belongs to: the latest one of its path opened by
     * then. Pages of a batch are written before its events.
     *
     * @param  Collection<int, PageView>  $pages
     */
    private static function pageOf(VisitEvent $event, Collection $pages): int
    {
        $before = $pages->filter(fn (PageView $page): bool => $page->viewed_at <= $event->happened_at);

        return (int) ($before->where('path', $event->path)->last() ?? $before->last() ?? $pages->first())?->id;
    }

    private static function track(VisitEvent $event): string
    {
        return $event->tilawa_id === null ? VisitEvent::RADIO : (string) $event->tilawa_id;
    }

    private static function name(VisitEvent $event): string
    {
        return $event->tilawa?->title ?? ($event->label === VisitEvent::RADIO ? __('Live radio') : __('a recitation'));
    }

    /**
     * @return array{key: string, icon: string, did: ?string, detail: ?string, answer: ?string, rating: ?string}
     */
    private static function row(string $key, string $icon, ?string $did, ?string $detail = null, ?string $answer = null, ?string $rating = null): array
    {
        return compact('key', 'icon', 'did', 'detail', 'answer', 'rating');
    }
}
