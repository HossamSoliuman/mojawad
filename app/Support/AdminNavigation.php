<?php

namespace App\Support;

use App\Models\ContentItem;
use App\Models\Tilawa;
use Illuminate\Support\Facades\Route;

/**
 * The admin sidebar: content is made per type, reviewed and sent out to the
 * channels, built from the library that intake fills.
 */
class AdminNavigation
{
    /**
     * @return list<array{label: ?string, items: list<array{label: string, icon: string, route: string, active: string, badge?: int, tone?: string}>}>
     */
    public static function sections(): array
    {
        $inReview = ContentItem::query()->inStage('review')->count();
        $failed = ContentItem::query()->inStage('failed')->count();
        $pendingRecitations = Tilawa::query()->pendingReview()->count();

        $sections = [
            ['label' => null, 'items' => [
                ['label' => __('Home'), 'icon' => 'fa-solid fa-house', 'route' => 'admin.dashboard', 'active' => 'admin.dashboard', 'badge' => $failed, 'tone' => 'danger'],
            ]],
            ['label' => __('Make'), 'items' => [
                ['label' => __('Long videos'), 'icon' => ContentItem::TYPE_ICONS['long_video'], 'route' => 'admin.make.long-videos', 'active' => 'admin.make.long-videos'],
                ['label' => __('Shorts'), 'icon' => ContentItem::TYPE_ICONS['short'], 'route' => 'admin.make.shorts', 'active' => 'admin.make.shorts'],
                ['label' => __('Posts'), 'icon' => ContentItem::TYPE_ICONS['post'], 'route' => 'admin.make.posts', 'active' => 'admin.make.posts'],
            ]],
            ['label' => __('Publish'), 'items' => [
                ['label' => __('Review'), 'icon' => 'fa-solid fa-eye', 'route' => 'admin.review', 'active' => 'admin.review', 'badge' => $inReview],
                ['label' => __('Calendar'), 'icon' => 'fa-solid fa-calendar-days', 'route' => 'admin.calendar', 'active' => 'admin.calendar'],
                ['label' => __('Channels'), 'icon' => 'fa-solid fa-satellite-dish', 'route' => 'admin.channels', 'active' => 'admin.channels'],
            ]],
            ['label' => __('Library'), 'items' => [
                ['label' => __('Recitations'), 'icon' => 'fa-solid fa-music', 'route' => 'admin.tilawat.index', 'active' => 'admin.tilawat.*|admin.recitations.*', 'badge' => $pendingRecitations],
                ['label' => __('Qaris'), 'icon' => 'fa-solid fa-microphone-lines', 'route' => 'admin.qaris.index', 'active' => 'admin.qaris.*'],
                ['label' => __('Collections'), 'icon' => 'fa-solid fa-layer-group', 'route' => 'admin.collections.index', 'active' => 'admin.collections.*'],
            ]],
            ['label' => __('Intake'), 'items' => [
                ['label' => __('YouTube import'), 'icon' => 'fa-brands fa-youtube', 'route' => 'admin.studio.index', 'active' => 'admin.studio.*'],
                ['label' => __('Factory'), 'icon' => 'fa-solid fa-industry', 'route' => 'admin.publishing.factory', 'active' => 'admin.publishing.factory'],
            ]],
            ['label' => __('Tools'), 'items' => [
                ['label' => __('Card studio'), 'icon' => 'fa-solid fa-clapperboard', 'route' => 'admin.publishing.production', 'active' => 'admin.publishing.production'],
                ['label' => __('Clip editor'), 'icon' => 'fa-solid fa-scissors', 'route' => 'admin.clips.index', 'active' => 'admin.clips.*'],
                ['label' => __('Card Lab'), 'icon' => 'fa-solid fa-flask', 'route' => 'admin.publishing.card-lab', 'active' => 'admin.publishing.card-lab'],
                ['label' => __('Post writer'), 'icon' => 'fa-brands fa-facebook', 'route' => 'admin.social.facebook', 'active' => 'admin.social.*'],
                ['label' => __('Site shorts'), 'icon' => 'fa-solid fa-mobile-screen-button', 'route' => 'admin.shorts.index', 'active' => 'admin.shorts.*'],
            ]],
            ['label' => __('Insights'), 'items' => [
                ['label' => __('Reports'), 'icon' => 'fa-solid fa-chart-line', 'route' => 'admin.reports', 'active' => 'admin.reports'],
                ['label' => __('Users'), 'icon' => 'fa-solid fa-users', 'route' => 'admin.users.index', 'active' => 'admin.users.*'],
            ]],
        ];

        return collect($sections)
            ->map(fn (array $section) => [
                'label' => $section['label'],
                'items' => collect($section['items'])->filter(fn (array $item) => Route::has($item['route']))->values()->all(),
            ])
            ->filter(fn (array $section) => $section['items'] !== [])
            ->values()
            ->all();
    }

    /**
     * @param  array{active: string}  $item
     */
    public static function isActive(array $item): bool
    {
        return request()->routeIs(...explode('|', $item['active']));
    }
}
