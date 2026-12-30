<?php

namespace App\Support;

use App\Models\ContentItem;
use App\Models\Tilawa;
use Illuminate\Support\Facades\Route;

/**
 * The admin sidebar: a short list of sections, each grouping its pages as tabs
 * shown in a strip at the top of every page of that section.
 */
class AdminNavigation
{
    /**
     * @return list<array{label: ?string, items: list<array{label: string, icon: string, route: string, badge: int, tone: ?string, tabs: list<array{label: string, route: string, active: string, badge: int}>}>}>
     */
    public static function sections(): array
    {
        return once(fn (): array => self::build());
    }

    /**
     * The sidebar item the current page belongs to, if any.
     *
     * @return array{label: string, icon: string, route: string, badge: int, tone: ?string, tabs: list<array{label: string, route: string, active: string, badge: int}>}|null
     */
    public static function current(): ?array
    {
        foreach (self::sections() as $section) {
            foreach ($section['items'] as $item) {
                if (self::isActive($item)) {
                    return $item;
                }
            }
        }

        return null;
    }

    /**
     * A sidebar item is active on any of its tabs; a tab on its own routes.
     *
     * @param  array{active?: string, tabs?: list<array{active: string}>}  $link
     */
    public static function isActive(array $link): bool
    {
        if (isset($link['tabs'])) {
            return collect($link['tabs'])->contains(fn (array $tab) => self::isActive($tab));
        }

        return request()->routeIs(...explode('|', $link['active']));
    }

    /**
     * @return list<array{label: ?string, items: list<array{label: string, icon: string, route: string, badge: int, tone: ?string, tabs: list<array{label: string, route: string, active: string, badge: int}>}>}>
     */
    private static function build(): array
    {
        $inReview = ContentItem::query()->inStage('review')
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');
        $failed = ContentItem::query()->inStage('failed')->count();
        $pendingRecitations = Tilawa::query()->pendingReview()->count();

        $sections = [
            [
                self::item(__('Home'), 'fa-solid fa-house', [
                    self::tab(__('Overview'), 'admin.dashboard'),
                    self::tab(__('Review'), 'admin.review', badge: (int) $inReview->sum()),
                ], badge: $failed, tone: 'danger'),
                self::item(__('Long videos'), ContentItem::TYPE_ICONS['long_video'], [
                    self::tab(__('Board'), 'admin.make.long-videos'),
                ], badge: (int) ($inReview['long_video'] ?? 0)),
                self::item(__('Shorts'), ContentItem::TYPE_ICONS['short'], [
                    self::tab(__('Board'), 'admin.make.shorts', 'admin.make.shorts|admin.make.shorts.edit'),
                    self::tab(__('Backgrounds'), 'admin.make.shorts.backgrounds'),
                    self::tab(__('Site shorts'), 'admin.shorts.index', 'admin.shorts.*'),
                ], badge: (int) ($inReview['short'] ?? 0)),
                self::item(__('Posts'), ContentItem::TYPE_ICONS['post'], [
                    self::tab(__('Board'), 'admin.make.posts'),
                ], badge: (int) ($inReview['post'] ?? 0)),
                self::item(__('Calendar'), 'fa-solid fa-calendar-days', [
                    self::tab(__('Calendar'), 'admin.calendar'),
                    self::tab(__('Channels'), 'admin.channels'),
                ]),
            ],
            [
                self::item(__('Library'), 'fa-solid fa-book-quran', [
                    self::tab(__('Recitations'), 'admin.tilawat.index', 'admin.tilawat.*|admin.recitations.*', $pendingRecitations),
                    self::tab(__('Qaris'), 'admin.qaris.index', 'admin.qaris.*'),
                    self::tab(__('Collections'), 'admin.collections.index', 'admin.collections.*'),
                    self::tab(__('YouTube import'), 'admin.studio.index', 'admin.studio.*'),
                    self::tab(__('Factory'), 'admin.publishing.factory'),
                ], badge: $pendingRecitations),
                self::item(__('Insights'), 'fa-solid fa-chart-line', [
                    self::tab(__('Reports'), 'admin.reports'),
                    self::tab(__('Users'), 'admin.users.index', 'admin.users.*'),
                ]),
            ],
        ];

        if (auth()->user()?->hasRole('admin')) {
            $sections[__('Visits')] = [
                self::item(__('Visitor and site'), 'fa-solid fa-arrows-left-right', [self::tab(__('Visitor and site'), 'admin.visits')]),
                self::item(__('On the site now'), 'fa-solid fa-satellite-dish', [self::tab(__('On the site now'), 'admin.visits.now')]),
                self::item(__('Countries'), 'fa-solid fa-earth-africa', [self::tab(__('Countries'), 'admin.visits.countries')]),
                self::item(__('Where they come from'), 'fa-solid fa-signs-post', [self::tab(__('Where they come from'), 'admin.visits.sources')]),
                self::item(__('What they do'), 'fa-solid fa-headphones', [self::tab(__('What they do'), 'admin.visits.listening')]),
                self::item(__('Speed'), 'fa-solid fa-gauge-high', [self::tab(__('Speed'), 'admin.visits.speed')]),
            ];
        }

        return collect($sections)
            ->map(fn (array $items, int|string $label) => [
                'label' => is_string($label) ? $label : null,
                'items' => collect($items)
                    ->map(function (array $item): ?array {
                        $item['tabs'] = collect($item['tabs'])->filter(fn (array $tab) => Route::has($tab['route']))->values()->all();

                        return $item['tabs'] === [] ? null : ['route' => $item['tabs'][0]['route']] + $item;
                    })
                    ->filter()
                    ->values()
                    ->all(),
            ])
            ->filter(fn (array $section) => $section['items'] !== [])
            ->values()
            ->all();
    }

    /**
     * @param  list<array{label: string, route: string, active: string, badge: int}>  $tabs
     * @return array{label: string, icon: string, badge: int, tone: ?string, tabs: list<array{label: string, route: string, active: string, badge: int}>}
     */
    private static function item(string $label, string $icon, array $tabs, int $badge = 0, ?string $tone = null): array
    {
        return compact('label', 'icon', 'badge', 'tone', 'tabs');
    }

    /**
     * @return array{label: string, route: string, active: string, badge: int}
     */
    private static function tab(string $label, string $route, ?string $active = null, int $badge = 0): array
    {
        return ['label' => $label, 'route' => $route, 'active' => $active ?? $route, 'badge' => $badge];
    }
}
