<?php

namespace App\Livewire\Admin;

use App\Models\Channel;
use App\Models\ContentItem;
use App\Models\Qari;
use App\Models\Tilawa;
use App\Services\ContentActions;
use App\Services\ContentSpine;
use App\Services\LongVideoDesk;
use App\Services\PublishingPipeline;
use App\Services\VideoCardService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The whole life of a long video on one page: pick recitations, make their
 * card video, review it, post it on its planned slot and follow it once it
 * is out. Every stage is a tab; a side panel holds the work on one video.
 */
class LongVideos extends Component
{
    public const STAGES = ['pick', 'make', 'review', 'ready', 'scheduled', 'live'];

    /** @var array<string, string> */
    public const STAGE_ICONS = [
        'pick' => 'fa-solid fa-list-check',
        'make' => 'fa-solid fa-wand-magic-sparkles',
        'review' => 'fa-solid fa-eye',
        'ready' => 'fa-solid fa-paper-plane',
        'scheduled' => 'fa-solid fa-calendar-check',
        'live' => 'fa-solid fa-tower-broadcast',
    ];

    /** @var list<string> */
    public const SORTS = ['newest', 'oldest', 'longest', 'shortest', 'played', 'mushaf'];

    /** How many recitations a suggestion picks: a week of daily posts. */
    public const SUGGEST = 7;

    /** The most picks one qari gets in a suggestion, while others are left. */
    private const SUGGEST_PER_QARI = 2;

    /** Long video stages that are still on their way out. */
    private const QUEUED = ['make', 'failed', 'review', 'ready', 'scheduled'];

    private const PAGE = 24;

    #[Url(except: '')]
    public string $stage = '';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: null)]
    public ?int $qari = null;

    #[Url(except: false)]
    public bool $missing = false;

    #[Url(except: 'newest')]
    public string $sort = 'newest';

    /** On Pick: list every qari's recitations instead of the qari cards. */
    #[Url(as: 'all', except: false)]
    public bool $allQaris = false;

    #[Url(as: 'item', except: null)]
    public ?int $openId = null;

    public int $limit = self::PAGE;

    /** @var list<int|string> */
    public array $picked = [];

    /** @var list<int|string> */
    public array $selected = [];

    public string $cardQariName = '';

    public string $cardSurahName = '';

    public string $cardExtraText = '';

    public string $cardRareBadge = '';

    /** @var array<string, string> */
    public array $links = [];

    /** @var array<string, string> */
    public array $times = [];

    public ?int $confirmingSendBackId = null;

    public ?int $previewingId = null;

    public ?int $confirmingRemoveId = null;

    public function mount(ContentSpine $spine): void
    {
        $spine->settleDue();

        if ($this->stage === 'failed') {
            $this->stage = 'make';
        }

        if ($this->openId !== null) {
            $this->open($this->openId);
        }

        if (! in_array($this->stage, self::STAGES, true)) {
            $this->stage = $this->defaultStage();
        }

        if (! in_array($this->sort, self::SORTS, true)) {
            $this->sort = 'newest';
        }
    }

    public static function sortName(string $sort): string
    {
        return match ($sort) {
            'oldest' => __('Oldest first'),
            'longest' => __('Longest first'),
            'shortest' => __('Shortest first'),
            'played' => __('Most played'),
            'mushaf' => __('Mushaf order'),
            default => __('Newest first'),
        };
    }

    /**
     * Seconds as 1:05:09, or 5:09 under an hour.
     */
    public static function length(int $seconds): string
    {
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $hours > 0
            ? sprintf('%d:%02d:%02d', $hours, $minutes, $seconds % 60)
            : sprintf('%d:%02d', $minutes, $seconds % 60);
    }

    public static function stageName(string $stage): string
    {
        return match ($stage) {
            'pick' => __('Pick'),
            'ready' => __('To post'),
            default => ContentItem::stageName($stage),
        };
    }

    // ── Lists ──────────────────────────────────────────────────────

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function counts(): array
    {
        $byStage = $this->itemQuery()
            ->selectRaw('stage, count(*) as total')
            ->groupBy('stage')
            ->pluck('total', 'stage');

        return [
            'pick' => $this->pickQuery()->count(),
            'make' => (int) ($byStage['make'] ?? 0) + (int) ($byStage['failed'] ?? 0),
            'review' => (int) ($byStage['review'] ?? 0),
            'ready' => (int) ($byStage['ready'] ?? 0),
            'scheduled' => (int) ($byStage['scheduled'] ?? 0),
            'live' => (int) ($byStage['live'] ?? 0),
            'failed' => (int) ($byStage['failed'] ?? 0),
        ];
    }

    /**
     * Recitations not yet made into a long video, in the chosen order.
     *
     * @return EloquentCollection<int, Tilawa>
     */
    #[Computed]
    public function pickList(): EloquentCollection
    {
        $query = $this->pickQuery()->with('qari')->withCount('clips');

        match ($this->sort) {
            'oldest' => $query->oldest()->oldest('id'),
            'longest' => $query->orderByDesc('duration')->latest('id'),
            'shortest' => $query->orderBy('duration')->latest('id'),
            'played' => $query->orderByDesc('plays_count')->latest()->latest('id'),
            'mushaf' => $query->orderByRaw('surah_number is null')->orderBy('surah_number')->orderByRaw('ayah_from asc nulls first')->orderBy('title_ar')->orderBy('id'),
            default => $query->latest()->latest('id'),
        };

        return $query->limit($this->limit + 1)->get();
    }

    /**
     * The qaris with recitations left to pick, each with how many are left
     * (within the search) and how many of their long videos are still on
     * their way out.
     *
     * @return EloquentCollection<int, Qari>
     */
    #[Computed]
    public function pickQaris(): EloquentCollection
    {
        $pickable = $this->pickQuery(byQari: false)
            ->selectRaw('qari_id, count(*) as total')
            ->groupBy('qari_id')
            ->pluck('total', 'qari_id');

        $queued = $this->queuedPerQari();
        $ids = $pickable->keys()->when($this->qari, fn (Collection $ids, int $qari) => $ids->push($qari));

        return Qari::query()
            ->whereIn('id', $ids)
            ->ordered()
            ->get()
            ->each(function (Qari $qari) use ($pickable, $queued): void {
                $qari->setAttribute('pickable_count', (int) ($pickable[$qari->id] ?? 0));
                $qari->setAttribute('queued_count', $queued[$qari->id] ?? 0);
            });
    }

    /**
     * The picked recitations still waiting on the Pick list, in pick order.
     *
     * @return EloquentCollection<int, Tilawa>
     */
    #[Computed]
    public function pickedTilawat(): EloquentCollection
    {
        $ids = $this->ids($this->picked);

        if ($ids === []) {
            return new EloquentCollection;
        }

        $order = array_flip($ids);

        return Tilawa::query()
            ->whereIn('id', $ids)
            ->whereNull('production_stage')
            ->with('qari')
            ->get()
            ->sortBy(fn (Tilawa $tilawa) => $order[$tilawa->id])
            ->values();
    }

    /**
     * The long videos of the open stage, in the order they are worked on.
     *
     * @return Collection<int, ContentItem>
     */
    #[Computed]
    public function items(): Collection
    {
        if ($this->stage === 'pick') {
            return collect();
        }

        $query = $this->itemQuery()->with(['subject', 'qari', 'deliveries']);

        if ($this->stage === 'make') {
            return $query->whereIn('stage', ['make', 'failed'])
                ->orderByRaw("case when stage = 'failed' then 0 else 1 end")
                ->orderByRaw('stage_changed_at desc nulls last')
                ->orderByDesc('id')
                ->limit($this->limit + 1)
                ->get();
        }

        $query->inStage($this->stage);

        return match ($this->stage) {
            'ready' => $query->get()
                ->sortBy(fn (ContentItem $item) => $this->plannedSlots->get($item->subject_id)['at'] ?? CarbonImmutable::maxValue())
                ->values()
                ->take($this->limit + 1),
            'scheduled' => $query->get()
                ->sortBy(fn (ContentItem $item) => $item->deliveries->filter->isPosted()->min('published_at'))
                ->values()
                ->take($this->limit + 1),
            'live' => $query
                ->when($this->missing, fn (Builder $q) => app(LongVideoDesk::class)->scopeMissingChannel($q))
                ->orderByRaw('stage_changed_at desc nulls last')
                ->orderByDesc('id')
                ->limit($this->limit + 1)
                ->get(),
            default => $query->orderByRaw('stage_changed_at desc nulls last')->orderByDesc('id')->limit($this->limit + 1)->get(),
        };
    }

    /**
     * Each approved video's planned slot, keyed by recitation id.
     *
     * @return Collection<int, array{tilawa: Tilawa, at: CarbonImmutable, kahf: bool, in_progress: bool, posted: bool}>
     */
    #[Computed]
    public function plannedSlots(): Collection
    {
        return app(LongVideoDesk::class)->slots();
    }

    #[Computed]
    public function missingCount(): int
    {
        return app(LongVideoDesk::class)->scopeMissingChannel($this->itemQuery()->inStage('live'))->count();
    }

    #[Computed]
    public function notRenderedCount(): int
    {
        return $this->notRenderedQuery()->count();
    }

    #[Computed]
    public function hasRendering(): bool
    {
        return Tilawa::query()->where('production_stage', 'preparing')->where('brand_status', 'processing')->exists();
    }

    /**
     * @return EloquentCollection<int, Qari>
     */
    #[Computed]
    public function qaris(): EloquentCollection
    {
        return Qari::query()->whereHas('tilawat')->ordered()->get();
    }

    /**
     * The manual channels long videos go out on.
     *
     * @return EloquentCollection<int, Channel>
     */
    #[Computed]
    public function channels(): EloquentCollection
    {
        return Channel::query()->active()->ordered()->get()
            ->filter(fn (Channel $channel) => $channel->accepts('long_video') && ! $channel->isAuto())
            ->values();
    }

    #[Computed]
    public function openItem(): ?ContentItem
    {
        return $this->openId === null
            ? null
            : ContentItem::query()->ofType('long_video')->with(['subject.qari', 'qari', 'deliveries'])->find($this->openId);
    }

    #[Computed]
    public function cardPreview(): string
    {
        $tilawa = $this->openItem?->subject;

        if (! $tilawa instanceof Tilawa) {
            return '';
        }

        return app(VideoCardService::class)->html([
            'tilawaTitle' => $tilawa->title_ar,
            'qariName' => $this->cardQariName,
            'surahName' => $this->cardSurahName,
            'extraText' => $this->cardExtraText,
            'rareBadge' => $this->cardRareBadge,
            'qariImage' => $tilawa->qari?->image_url,
        ]);
    }

    // ── Navigation ─────────────────────────────────────────────────

    public function selectStage(string $stage): void
    {
        abort_unless(in_array($stage, self::STAGES, true), 404);

        $this->stage = $stage;
        $this->limit = self::PAGE;
        $this->allQaris = false;
        $this->picked = [];
        $this->selected = [];
    }

    public function updatedSearch(): void
    {
        $this->limit = self::PAGE;
    }

    public function updatedQari(): void
    {
        $this->limit = self::PAGE;
    }

    public function updatedSort(): void
    {
        if (! in_array($this->sort, self::SORTS, true)) {
            $this->sort = 'newest';
        }

        $this->limit = self::PAGE;
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->qari = null;
        $this->limit = self::PAGE;
    }

    public function showAllQaris(): void
    {
        $this->qari = null;
        $this->allQaris = true;
        $this->limit = self::PAGE;
    }

    /**
     * Leave a qari's recitations (or a search) for the qari cards.
     */
    public function backToQaris(): void
    {
        $this->clearFilters();
        $this->allQaris = false;
    }

    public function toggleMissing(): void
    {
        $this->missing = ! $this->missing;
        $this->limit = self::PAGE;
    }

    public function loadMore(): void
    {
        $this->limit += self::PAGE;
    }

    // ── Pick ───────────────────────────────────────────────────────

    /**
     * Start one recitation's long video, rendering it straight away with its
     * card defaults when asked.
     */
    public function add(int $tilawaId, bool $render, ContentActions $actions, PublishingPipeline $pipeline): void
    {
        $tilawa = Tilawa::query()->whereNull('production_stage')->find($tilawaId);

        $this->picked = array_values(array_diff($this->ids($this->picked), [$tilawaId]));

        if ($tilawa === null) {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return;
        }

        $actions->startLongVideo($tilawa);

        if ($render) {
            $pipeline->prepare($tilawa->refresh());
            $this->toast(__('Added to Make. Rendering started.'));

            return;
        }

        $this->toast(__('Added to Make.'), undo: [$tilawa->id]);
    }

    /**
     * Start a long video for every picked recitation, optionally rendering
     * each straight away with its card defaults.
     */
    public function addPicked(bool $render, ContentActions $actions, PublishingPipeline $pipeline): void
    {
        $tilawat = Tilawa::query()->whereIn('id', $this->ids($this->picked))->whereNull('production_stage')->get();

        foreach ($tilawat as $tilawa) {
            $actions->startLongVideo($tilawa);

            if ($render) {
                $pipeline->prepare($tilawa->refresh());
            }
        }

        $this->picked = [];

        if ($tilawat->isEmpty()) {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return;
        }

        $this->toast(
            trans_choice('{1} One recitation added.|[2,*] :count recitations added.', $tilawat->count()),
            undo: $render ? null : $tilawat->pluck('id')->all(),
        );
    }

    /**
     * Pick every recitation shown, or unpick them when all are picked. Picks
     * made under other filters are kept.
     */
    public function togglePickAll(): void
    {
        $visible = $this->pickList->take($this->limit)->pluck('id')->all();
        $picked = $this->ids($this->picked);

        $this->picked = array_diff($visible, $picked) === []
            ? array_values(array_diff($picked, $visible))
            : array_values(array_unique(array_merge($picked, $visible)));
    }

    public function unpick(int $tilawaId): void
    {
        $this->picked = array_values(array_diff($this->ids($this->picked), [$tilawaId]));
    }

    public function clearPicked(): void
    {
        $this->picked = [];
    }

    /**
     * Pick a week of recitations that keeps the queue varied: each pick goes
     * to the qari with the fewest videos on their way out, no qari gets more
     * than two while others are left, and a surah with no long video yet is
     * preferred. Longest waiting first.
     */
    public function suggestPicks(): void
    {
        $picked = $this->ids($this->picked);

        $pools = $this->pickQuery()
            ->whereNotIn('id', $picked)
            ->oldest()
            ->oldest('id')
            ->get(['id', 'qari_id', 'surah_number'])
            ->groupBy('qari_id');

        $load = $this->queuedPerQari();

        foreach (Tilawa::query()->whereIn('id', $picked)->pluck('qari_id') as $qariId) {
            $load[$qariId] = ($load[$qariId] ?? 0) + 1;
        }

        $usedSurahs = Tilawa::query()
            ->where(fn (Builder $q) => $q->whereNotNull('production_stage')->orWhereIn('id', $picked))
            ->whereNotNull('surah_number')
            ->pluck('surah_number')
            ->flip()
            ->all();

        $rank = $this->qaris->pluck('id')->flip();
        $added = [];
        $taken = [];

        while (count($added) < self::SUGGEST && $pools->isNotEmpty()) {
            $open = $pools->keys()->filter(fn ($id) => ($taken[$id] ?? 0) < self::SUGGEST_PER_QARI);
            $qariId = ($open->isEmpty() ? $pools->keys() : $open)->sortBy(fn ($id) => [$load[$id] ?? 0, $rank[$id] ?? PHP_INT_MAX])->first();
            $taken[$qariId] = ($taken[$qariId] ?? 0) + 1;
            $pool = $pools->get($qariId);
            $choice = $pool->first(fn (Tilawa $tilawa) => ! isset($usedSurahs[$tilawa->surah_number])) ?? $pool->first();

            $added[] = $choice->id;
            $load[$qariId] = ($load[$qariId] ?? 0) + 1;

            if ($choice->surah_number !== null) {
                $usedSurahs[$choice->surah_number] = true;
            }

            $rest = $pool->reject(fn (Tilawa $tilawa) => $tilawa->id === $choice->id)->values();

            if ($rest->isEmpty()) {
                $pools->forget($qariId);
            } else {
                $pools->put($qariId, $rest);
            }
        }

        $this->picked = array_values(array_merge($picked, $added));
        $this->toast(
            trans_choice('{0} Nothing left to pick.|{1} One recitation picked.|[2,*] :count recitations picked, spread across qaris.', count($added)),
            $added === [] ? 'error' : 'success',
        );
    }

    /**
     * Take recitations that were just added back to the Pick list.
     *
     * @param  list<int|string>  $ids
     */
    #[On('long-videos-undo-add')]
    public function undoAdd(array $ids): void
    {
        $undone = ContentItem::query()
            ->ofType('long_video')
            ->whereHasMorph('subject', [Tilawa::class], fn (Builder $q) => $q->whereIn('id', $this->ids($ids)))
            ->with('subject')
            ->get()
            ->filter(fn (ContentItem $item) => $this->returnToPick($item))
            ->count();

        $this->toast(
            trans_choice('{0} That is not possible at this stage.|{1} Moved back to Pick.|[2,*] :count moved back to Pick.', $undone),
            $undone > 0 ? 'success' : 'error',
        );
    }

    // ── Make ───────────────────────────────────────────────────────

    public function renderVideo(int $itemId, PublishingPipeline $pipeline): void
    {
        $tilawa = $this->tilawaOf($this->item($itemId));

        if ($tilawa->production_stage !== 'preparing' || $tilawa->brand_status === 'processing') {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return;
        }

        $pipeline->prepare($tilawa);
        $this->toast(__('Rendering started.'));
    }

    public function cancelRender(int $itemId, PublishingPipeline $pipeline): void
    {
        $tilawa = $this->tilawaOf($this->item($itemId));

        if ($tilawa->production_stage !== 'preparing' || ! $pipeline->cancel($tilawa)) {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return;
        }

        $this->toast(__('Render cancelled.'));
    }

    /**
     * Render every selected video, or every one not rendered yet when none is
     * selected, each with its saved card or the card defaults.
     */
    public function renderMany(PublishingPipeline $pipeline): void
    {
        $items = $this->selected !== []
            ? $this->itemQuery()->whereIn('stage', ['make', 'failed'])->whereIn('id', $this->ids($this->selected))->with('subject')->get()
            : $this->notRenderedQuery()->with('subject')->get();

        $started = 0;

        foreach ($items as $item) {
            $tilawa = $item->subject;

            if ($tilawa instanceof Tilawa && $tilawa->production_stage === 'preparing' && $tilawa->brand_status !== 'processing') {
                $pipeline->prepare($tilawa);
                $started++;
            }
        }

        $this->selected = [];
        $this->toast(trans_choice('{0} Nothing to render.|{1} One render started.|[2,*] :count renders started.', $started), $started > 0 ? 'success' : 'error');
    }

    /**
     * Take a video that is not rendering back to the Pick list. Its card
     * settings are kept for when it is picked again.
     */
    public function removeFromMake(int $itemId): void
    {
        if (! $this->returnToPick($this->item($itemId))) {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return;
        }

        if ($this->openId === $itemId) {
            $this->close();
        }

        $this->selected = array_values(array_diff($this->ids($this->selected), [$itemId]));
        $this->toast(__('Moved back to Pick.'));
    }

    public function saveCard(): void
    {
        if ($this->persistCard() !== null) {
            $this->toast(__('Card saved.'));
        }
    }

    public function saveAndRender(PublishingPipeline $pipeline): void
    {
        $tilawa = $this->persistCard();

        if ($tilawa === null) {
            return;
        }

        $pipeline->prepare($tilawa);
        $this->toast(__('Rendering started.'));
    }

    // ── Review ─────────────────────────────────────────────────────

    public function approve(int $itemId, ContentActions $actions): void
    {
        $done = $actions->approve($this->item($itemId));

        $this->toast($done ? __('Approved. It is booked into the next free slot.') : __('That is not possible at this stage.'), $done ? 'success' : 'error');

        if ($done) {
            $this->previewingId = null;
        }

        if ($done && $this->openId === $itemId) {
            $this->open($itemId);
        }
    }

    public function preview(int $itemId): void
    {
        $this->previewingId = $itemId;
    }

    public function closePreview(): void
    {
        $this->previewingId = null;
    }

    #[Computed]
    public function previewItem(): ?ContentItem
    {
        if ($this->previewingId === null) {
            return null;
        }

        $item = ContentItem::query()->ofType('long_video')->with('subject')->find($this->previewingId);

        return $item?->subject instanceof Tilawa && $item->subject->brand_video_url ? $item : null;
    }

    public function confirmRemove(int $itemId): void
    {
        $this->previewingId = null;
        $this->confirmingRemoveId = $itemId;
    }

    public function cancelRemove(): void
    {
        $this->confirmingRemoveId = null;
    }

    /**
     * Drop a rendered video waiting for review and take it back one stage,
     * to Make, with its card settings kept.
     */
    public function removeVideo(): void
    {
        if ($this->confirmingRemoveId === null) {
            return;
        }

        $itemId = $this->confirmingRemoveId;
        $this->confirmingRemoveId = null;
        $item = $this->item($itemId);
        $tilawa = $this->tilawaOf($item);
        $videoPath = $tilawa->brand_video_path;

        if ($item->stage !== 'review' || $tilawa->production_stage !== 'preparing' || $tilawa->brand_status === 'processing') {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return;
        }

        $tilawa->update(['brand_video_path' => null, 'brand_status' => 'none', 'brand_error' => null]);

        if ($videoPath) {
            Storage::disk(config('publishing.disk'))->delete($videoPath);
        }

        if ($this->openId === $itemId) {
            $this->close();
        }

        $this->selected = array_values(array_diff($this->ids($this->selected), [$itemId]));
        $this->toast(__('Video removed and moved back to Make.'));
    }

    public function backToReview(int $itemId, ContentActions $actions): void
    {
        $done = $actions->backToReview($this->item($itemId));

        $this->toast($done ? __('Moved back to Review.') : __('That is not possible at this stage.'), $done ? 'success' : 'error');

        if ($done && $this->openId === $itemId) {
            $this->close();
        }
    }

    public function confirmSendBack(int $itemId): void
    {
        $this->confirmingSendBackId = $itemId;
    }

    public function cancelSendBack(): void
    {
        $this->confirmingSendBackId = null;
    }

    public function sendBack(ContentActions $actions): void
    {
        if ($this->confirmingSendBackId === null) {
            return;
        }

        $itemId = $this->confirmingSendBackId;
        $this->confirmingSendBackId = null;
        $done = $actions->sendBack($this->item($itemId));

        $this->toast($done ? __('Back in Make. Edit the card and render it again.') : __('That is not possible at this stage.'), $done ? 'success' : 'error');

        if ($done && $this->openId === $itemId) {
            $this->open($itemId);
        }
    }

    // ── Posting ────────────────────────────────────────────────────

    /**
     * Record that the open video went out on a channel: scheduled on the
     * platform for the time in the form, or posted right now.
     */
    public function markPosted(string $channel, bool $now, ContentActions $actions): void
    {
        $item = $this->item((int) $this->openId);

        $this->validate([
            "links.$channel" => ['nullable', 'url', 'max:2048'],
            "times.$channel" => $now ? ['nullable'] : ['required', 'date'],
        ], [], [
            "links.$channel" => __('link'),
            "times.$channel" => __('time'),
        ]);

        $goesLiveAt = $now ? null : CarbonImmutable::parse($this->times[$channel], app(LongVideoDesk::class)->timezone());
        $done = $actions->markPosted($item, $channel, $this->links[$channel] ?? null, $goesLiveAt, Auth::id());

        $this->toast($done ? __('Marked as posted.') : __('That is not possible at this stage.'), $done ? 'success' : 'error');

        if ($done) {
            $this->open($item->id, keepStage: true);
        }
    }

    public function saveLink(string $channel, ContentActions $actions): void
    {
        $this->validate(["links.$channel" => ['required', 'url', 'max:2048']], [], ["links.$channel" => __('link')]);

        $done = $actions->saveLink($this->item((int) $this->openId), $channel, $this->links[$channel]);

        $this->toast($done ? __('Link saved.') : __('That is not possible at this stage.'), $done ? 'success' : 'error');
    }

    public function unmarkPosted(string $channel, ContentActions $actions): void
    {
        $item = $this->item((int) $this->openId);
        $done = $actions->unmarkPosted($item, $channel);

        $this->toast($done ? __('Undone.') : __('That is not possible at this stage.'), $done ? 'success' : 'error');

        if ($done) {
            $this->open($item->id, keepStage: true);
        }
    }

    /**
     * Open the folder holding the rendered video, with the file selected, so
     * it can be dragged into the platform's uploader.
     */
    public function revealVideo(int $itemId): void
    {
        $tilawa = $this->tilawaOf($this->item($itemId));
        $disk = Storage::disk(config('publishing.disk'));

        abort_unless($tilawa->brand_video_path && $disk->exists($tilawa->brand_video_path), 404);

        $absolutePath = realpath($disk->path($tilawa->brand_video_path));

        abort_unless($absolutePath !== false, 404);

        if (PHP_OS_FAMILY === 'Windows') {
            /**
             * Explorer parses its own command line: /select, must stay unquoted with only the
             * path quoted, and Explorer exits with code 1 on success, so the result is not thrown on.
             */
            Process::run('explorer.exe /select,"'.$absolutePath.'"');

            return;
        }

        Process::run(PHP_OS_FAMILY === 'Darwin' ? ['open', '-R', $absolutePath] : ['xdg-open', dirname($absolutePath)])->throw();
    }

    // ── Panel ──────────────────────────────────────────────────────

    public function open(int $itemId, bool $keepStage = false): void
    {
        $item = ContentItem::query()->ofType('long_video')->with(['subject.qari', 'deliveries'])->find($itemId);

        if ($item === null || ! $item->subject instanceof Tilawa) {
            $this->close();

            return;
        }

        $this->openId = $item->id;

        if (! $keepStage) {
            $this->stage = $item->stage === 'failed' ? 'make' : $item->stage;
        }

        $data = app(VideoCardService::class)->dataFor($item->subject);
        $this->cardQariName = (string) ($data['qariName'] ?? '');
        $this->cardSurahName = (string) ($data['surahName'] ?? '');
        $this->cardExtraText = (string) ($data['extraText'] ?? '');
        $this->cardRareBadge = $data['rareBadge'];

        $this->links = $item->deliveries->mapWithKeys(fn ($delivery) => [$delivery->channel => (string) $delivery->external_url])->all();
        $this->times = $this->plannedTimes($item);
        $this->resetValidation();
        $this->forget();
    }

    public function close(): void
    {
        $this->openId = null;
        $this->links = [];
        $this->times = [];
        $this->resetValidation();
    }

    public function render(): View
    {
        return view('livewire.admin.long-videos', [
            'desk' => app(LongVideoDesk::class),
            'timezone' => app(LongVideoDesk::class)->timezone(),
        ]);
    }

    // ── Helpers ────────────────────────────────────────────────────

    /**
     * @return Builder<ContentItem>
     */
    private function itemQuery(): Builder
    {
        $needle = trim($this->search);

        return ContentItem::query()
            ->ofType('long_video')
            ->when($this->qari, fn (Builder $q, int $qari) => $q->where('qari_id', $qari))
            ->when($needle !== '', fn (Builder $q) => $q->where(function (Builder $q) use ($needle): void {
                $q->whereLike('title', "%{$needle}%")
                    ->orWhereHas('qari', fn (Builder $q) => $q->whereLike('name_ar', "%{$needle}%")->orWhereLike('name_en', "%{$needle}%"));
            }));
    }

    /**
     * @return Builder<Tilawa>
     */
    private function pickQuery(bool $byQari = true): Builder
    {
        $needle = trim($this->search);

        return Tilawa::query()
            ->whereNull('production_stage')
            ->whereDoesntHave('longVideo')
            ->when($byQari && $this->qari, fn (Builder $q) => $q->where('qari_id', $this->qari))
            ->when($needle !== '', fn (Builder $q) => $q->where(function (Builder $q) use ($needle): void {
                $q->whereLike('title_ar', "%{$needle}%")
                    ->orWhereHas('qari', fn (Builder $q) => $q->whereLike('name_ar', "%{$needle}%")->orWhereLike('name_en', "%{$needle}%"));
            }));
    }

    /**
     * Videos in Make that were never rendered, within the current filters.
     *
     * @return Builder<ContentItem>
     */
    private function notRenderedQuery(): Builder
    {
        return $this->itemQuery()
            ->inStage('make')
            ->whereHasMorph('subject', [Tilawa::class], fn (Builder $q) => $q->where('brand_status', 'none'));
    }

    /**
     * How many long videos of each qari are still on their way out.
     *
     * @return array<int, int>
     */
    private function queuedPerQari(): array
    {
        return ContentItem::query()
            ->ofType('long_video')
            ->whereIn('stage', self::QUEUED)
            ->whereNotNull('qari_id')
            ->selectRaw('qari_id, count(*) as total')
            ->groupBy('qari_id')
            ->pluck('total', 'qari_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * Send a video that is not rendering and never went out back to the Pick
     * list. Its card settings are kept for when it is picked again.
     */
    private function returnToPick(ContentItem $item): bool
    {
        $tilawa = $item->subject;

        if (! $tilawa instanceof Tilawa || $tilawa->production_stage !== 'preparing' || $tilawa->brand_status === 'processing' || $item->deliveries()->exists()) {
            return false;
        }

        $tilawa->update([
            'production_stage' => null,
            'brand_status' => $tilawa->brand_status === 'failed' ? 'none' : $tilawa->brand_status,
            'brand_error' => null,
        ]);

        return true;
    }

    private function defaultStage(): string
    {
        $counts = $this->counts;

        foreach (['review', 'make', 'ready'] as $stage) {
            if ($counts[$stage] > 0) {
                return $stage;
            }
        }

        return 'pick';
    }

    /**
     * The planned slot, as the form's local time, for every channel the video
     * has not gone out on yet. Left empty when the slot has already passed.
     *
     * @return array<string, string>
     */
    private function plannedTimes(ContentItem $item): array
    {
        if (! in_array($item->stage, ['ready', 'scheduled', 'live'], true)) {
            return [];
        }

        $slot = $this->plannedSlots->get($item->subject_id)['at'] ?? null;

        if ($slot === null || $slot->isPast()) {
            return [];
        }

        return $this->channels
            ->reject(fn (Channel $channel) => $item->deliveryTo($channel->key)?->isPosted())
            ->mapWithKeys(fn (Channel $channel) => [$channel->key => $slot->format('Y-m-d\TH:i')])
            ->all();
    }

    private function persistCard(): ?Tilawa
    {
        $this->validate([
            'cardQariName' => ['nullable', 'string', 'max:120'],
            'cardSurahName' => ['nullable', 'string', 'max:160'],
            'cardExtraText' => ['nullable', 'string', 'max:600'],
            'cardRareBadge' => ['nullable', 'string', 'max:60'],
        ], [], [
            'cardQariName' => __('Qari name'),
            'cardSurahName' => __('Surah name'),
            'cardExtraText' => __('Description / info (optional)'),
            'cardRareBadge' => __('Rare recitation text'),
        ]);

        $tilawa = $this->tilawaOf($this->item((int) $this->openId));

        if ($tilawa->production_stage !== 'preparing' || $tilawa->brand_status === 'processing') {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return null;
        }

        $tilawa->update(['brand_card' => array_merge($tilawa->brand_card ?? [], [
            'qari_name' => trim($this->cardQariName) ?: null,
            'surah_name' => trim($this->cardSurahName) ?: null,
            'extra_text' => trim($this->cardExtraText) ?: null,
            'rare_badge' => trim($this->cardRareBadge),
        ])]);

        return $tilawa;
    }

    private function item(int $itemId): ContentItem
    {
        return ContentItem::query()->ofType('long_video')->with(['subject', 'deliveries'])->findOrFail($itemId);
    }

    private function tilawaOf(ContentItem $item): Tilawa
    {
        abort_unless($item->subject instanceof Tilawa, 404);

        return $item->subject;
    }

    /**
     * @param  list<int|string>  $values
     * @return list<int>
     */
    private function ids(array $values): array
    {
        return array_values(array_unique(array_map('intval', $values)));
    }

    private function forget(): void
    {
        unset($this->counts, $this->pickList, $this->pickQaris, $this->pickedTilawat, $this->items, $this->plannedSlots, $this->missingCount, $this->notRenderedCount, $this->hasRendering, $this->openItem, $this->cardPreview);
    }

    /**
     * @param  list<int>|null  $undo  recitations the toast offers to take back to Pick
     */
    private function toast(string $message, string $tone = 'success', ?array $undo = null): void
    {
        $this->forget();

        $action = $undo === null || $undo === [] ? null : [
            'label' => __('Undo'),
            'event' => 'long-videos-undo-add',
            'params' => ['ids' => array_values($undo)],
        ];

        $this->dispatch('admin-toast', message: $message, tone: $tone, action: $action);
    }
}
