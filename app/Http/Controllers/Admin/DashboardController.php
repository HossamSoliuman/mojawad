<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\ContentItem;
use App\Models\Delivery;
use App\Models\DownloadLog;
use App\Models\Like;
use App\Models\Tilawa;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

/**
 * Home: what needs a decision, what failed, what goes out next and how each
 * content type moves through its stages.
 */
class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $weekAgo = now()->subDays(7);

        $counts = ContentItem::query()
            ->selectRaw('type, stage, count(*) as total')
            ->groupBy('type', 'stage')
            ->get()
            ->groupBy('type')
            ->map(fn ($rows) => $rows->pluck('total', 'stage'));

        $pipeline = collect(ContentItem::TYPES)->mapWithKeys(fn (string $type) => [$type => collect(ContentItem::stagesFor($type))
            ->mapWithKeys(fn (string $stage) => [$stage => (int) ($counts[$type][$stage] ?? 0)])
            ->all()]);

        $needsReview = ContentItem::query()->inStage('review')->with(['subject', 'qari'])->orderByRaw('stage_changed_at desc nulls last')->limit(6)->get();
        $failed = ContentItem::query()->inStage('failed')->with(['subject', 'qari'])->orderByRaw('stage_changed_at desc nulls last')->limit(6)->get();

        $upcoming = Delivery::query()
            ->with('contentItem.subject')
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('status', 'completed')->where('published_at', '>', now()))
                ->orWhere(fn (Builder $q) => $q->where('status', 'pending')->where('scheduled_at', '>', now())))
            ->get()
            ->sortBy(fn (Delivery $delivery) => $delivery->goesOutAt())
            ->take(8)
            ->values();

        $channels = Channel::query()->active()->ordered()
            ->withCount(['deliveries as posted_30d' => fn (Builder $q) => $q->where('status', 'completed')
                ->whereBetween('published_at', [now()->subDays(30), now()])])
            ->get();

        $site = [
            'live_recitations' => Tilawa::query()->where('status', 'active')->count(),
            'listens' => (int) Tilawa::query()->sum('plays_count'),
            'downloads_7d' => DownloadLog::query()->where('downloaded_at', '>=', $weekAgo)->count(),
            'likes_7d' => Like::query()->where('created_at', '>=', $weekAgo)->count(),
            'pending_recitations' => Tilawa::query()->pendingReview()->count(),
        ];

        return view('admin.dashboard', compact('pipeline', 'needsReview', 'failed', 'upcoming', 'channels', 'site'));
    }
}
