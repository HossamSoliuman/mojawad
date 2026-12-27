<?php

namespace App\Livewire\Admin;

use App\Models\Channel;
use App\Models\ContentItem;
use App\Models\Qari;
use App\Models\Tilawa;
use App\Models\VideoClip;
use App\Services\AutoShortQueue;
use App\Services\ContentActions;
use App\Services\ContentSpine;
use App\Services\ShortDesk;
use App\Services\ShortDrafts;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Process;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The whole life of a short on one page: pick the recitations to cut shorts
 * from, follow them while they are made, watch and judge each one, post it on
 * its planned slot and follow it once it is out. Every stage is a tab; a side
 * panel holds the work on one short and a player runs through the review.
 */
class Shorts extends Component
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
    public const SORTS = ['fewest', 'played', 'newest', 'longest', 'mushaf'];

    /** The most picks one qari gets in a suggestion, while others are left. */
    private const SUGGEST_PER_QARI = 3;

    /** Short stages that are still on their way out. */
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

    #[Url(except: 'fewest')]
    public string $sort = 'fewest';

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

    /** @var array<string, string> */
    public array $links = [];

    /** @var array<string, string> */
    public array $times = [];

    /** The short the review player is showing. */
    public ?int $playingId = null;

    public ?int $confirmingDiscardId = null;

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
            $this->sort = 'fewest';
        }
    }

    public static function sortName(string $sort): string
    {
        return match ($sort) {
            'played' => __('Most played'),
            'newest' => __('Newest first'),
            'longest' => __('Longest first'),
            'mushaf' => __('Mushaf order'),
            default => __('Fewest shorts first'),
        };
    }

    public static function stageName(string $stage): string
    {
        return match ($stage) {
            'pick' => __('Pick'),
            'ready' => __('To post'),
            default => ContentItem::stageName($stage),
        };
    }

    /**
     * Seconds as 1:05, or 1:02:05 past an hour.
     */
    public static function clock(float|int $seconds): string
    {
        $seconds = (int) round($seconds);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $hours > 0
            ? sprintf('%d:%02d:%02d', $hours, $minutes, $seconds % 60)
            : sprintf('%d:%02d', $minutes, $seconds % 60);
    }

    /**
     * What a short in Make is waiting on, as a state key.
     */
    public static function makeState(VideoClip $clip): string
    {
        return match (true) {
            $clip->isDraft() => 'draft',
            $clip->status === 'failed' => 'failed',
            $clip->isStuck() => 'stuck',
            $clip->status === 'processing' && $clip->isAuto() && empty($clip->subtitles) => 'finding',
            $clip->status === 'processing' && ($clip->subtitles['state'] ?? null) === 'working' => 'timing',
            $clip->status === 'processing' => 'rendering',
            default => 'waiting',
        };
    }

    /**
     * A short that failed or got stuck can be made again while its recitation
     * is still there.
     */
    public static function canRetry(VideoClip $clip): bool
    {
        return in_array(self::makeState($clip), ['failed', 'stuck'], true) && $clip->tilawa !== null;
    }

    /**
     * How many shorts a week of the posting plan holds.
     */
    public static function weekOfShorts(): int
    {
        return 7 * max(1, count((array) config('clips.schedule.daily', [])));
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
     * Recitations long enough to give a short, in the chosen order.
     *
     * @return EloquentCollection<int, Tilawa>
     */
    #[Computed]
    public function pickList(): EloquentCollection
    {
        $query = $this->pickQuery()->with('qari')->withCount('clips');

        match ($this->sort) {
            'played' => $query->orderByDesc('plays_count')->latest('id'),
            'newest' => $query->latest()->latest('id'),
            'longest' => $query->orderByDesc('duration')->latest('id'),
            'mushaf' => $query->orderByRaw('surah_number is null')->orderBy('surah_number')->orderByRaw('ayah_from asc nulls first')->orderBy('title_ar')->orderBy('id'),
            default => $query->orderBy('clips_count')->orderByDesc('plays_count')->latest('id'),
        };

        return $query->limit($this->limit + 1)->get();
    }

    /**
     * The qaris with recitations that can give a short, each with how many
     * (within the search), how many have no short yet and how many of their
     * shorts are still on their way out.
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

        $fresh = $this->pickQuery(byQari: false)
            ->whereDoesntHave('clips')
            ->selectRaw('qari_id, count(*) as total')
            ->groupBy('qari_id')
            ->pluck('total', 'qari_id');

        $queued = $this->queuedPerQari();
        $ids = $pickable->keys()->when($this->qari, fn (Collection $ids, int $qari) => $ids->push($qari));

        return Qari::query()
            ->whereIn('id', $ids)
            ->ordered()
            ->get()
            ->each(function (Qari $qari) use ($pickable, $fresh, $queued): void {
                $qari->setAttribute('pickable_count', (int) ($pickable[$qari->id] ?? 0));
                $qari->setAttribute('fresh_count', (int) ($fresh[$qari->id] ?? 0));
                $qari->setAttribute('queued_count', $queued[$qari->id] ?? 0);
            });
    }

    /**
     * The picked recitations, in pick order.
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
            ->with('qari')
            ->get()
            ->sortBy(fn (Tilawa $tilawa) => $order[$tilawa->id])
            ->values();
    }

    /**
     * The shorts of the open stage, in the order they are worked on.
     *
     * @return Collection<int, ContentItem>
     */
    #[Computed]
    public function items(): Collection
    {
        if ($this->stage === 'pick') {
            return collect();
        }

        $query = $this->itemQuery()->with(['subject.tilawa', 'qari', 'deliveries']);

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
            'review' => $query->orderByRaw('stage_changed_at asc nulls first')->orderBy('id')->limit($this->limit + 1)->get(),
            'ready' => $query->get()
                ->sortBy(fn (ContentItem $item) => $this->plannedSlots->get($item->id) ?? CarbonImmutable::maxValue())
                ->values()
                ->take($this->limit + 1),
            'scheduled' => $query->get()
                ->sortBy(fn (ContentItem $item) => $item->deliveries->map->goesOutAt()->filter()->min())
                ->values()
                ->take($this->limit + 1),
            'live' => $query
                ->when($this->missing, fn (Builder $q) => app(ShortDesk::class)->scopeMissingChannel($q))
                ->orderByRaw('stage_changed_at desc nulls last')
                ->orderByDesc('id')
                ->limit($this->limit + 1)
                ->get(),
            default => $query->orderByRaw('stage_changed_at desc nulls last')->orderByDesc('id')->limit($this->limit + 1)->get(),
        };
    }

    /**
     * Each approved short's planned slot, keyed by content item id.
     *
     * @return Collection<int, CarbonImmutable>
     */
    #[Computed]
    public function plannedSlots(): Collection
    {
        return app(ShortDesk::class)->slots();
    }

    #[Computed]
    public function missingCount(): int
    {
        return app(ShortDesk::class)->scopeMissingChannel($this->itemQuery()->inStage('live'))->count();
    }

    /**
     * Whether a short is being made, so the page keeps itself up to date.
     */
    #[Computed]
    public function isWorking(): bool
    {
        return VideoClip::query()
            ->where(fn (Builder $q) => $q->where('status', 'pending')->orWhere(fn (Builder $q) => $q
                ->where('status', 'processing')
                ->where('updated_at', '>=', now()->subMinutes(VideoClip::STUCK_AFTER_MINUTES))))
            ->exists();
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
     * The manual channels shorts go out on.
     *
     * @return EloquentCollection<int, Channel>
     */
    #[Computed]
    public function channels(): EloquentCollection
    {
        return Channel::query()->active()->ordered()->get()
            ->filter(fn (Channel $channel) => $channel->accepts('short') && ! $channel->isAuto())
            ->values();
    }

    #[Computed]
    public function openItem(): ?ContentItem
    {
        return $this->openId === null
            ? null
            : ContentItem::query()->ofType('short')->with(['subject.tilawa.qari', 'qari', 'deliveries'])->find($this->openId);
    }

    /**
     * The shorts waiting for review, in the order the player runs through them.
     *
     * @return list<int>
     */
    #[Computed]
    public function reviewIds(): array
    {
        return $this->itemQuery()
            ->inStage('review')
            ->orderByRaw('stage_changed_at asc nulls first')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    #[Computed]
    public function playerItem(): ?ContentItem
    {
        if ($this->playingId === null) {
            return null;
        }

        $item = ContentItem::query()->ofType('short')->inStage('review')->with(['subject.tilawa.qari', 'qari'])->find($this->playingId);

        return $item?->subject instanceof VideoClip && $item->subject->output_url ? $item : null;
    }

    // ── Navigation ─────────────────────────────────────────────────

    public function selectStage(string $stage): void
    {
        abort_unless(in_array($stage, self::STAGES, true), 404);

        $this->stage = $stage;
        $this->limit = self::PAGE;
        $this->allQaris = false;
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
            $this->sort = 'fewest';
        }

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
        $this->search = '';
        $this->qari = null;
        $this->allQaris = false;
        $this->limit = self::PAGE;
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
     * Cut one more short from a recitation: the passage is found and the short
     * rendered in the background.
     */
    public function makeShort(int $tilawaId, AutoShortQueue $queue): void
    {
        $tilawa = Tilawa::query()->find($tilawaId);

        $this->picked = array_values(array_diff($this->ids($this->picked), [$tilawaId]));

        if ($tilawa === null || ! $queue->canQueueFor($tilawa)) {
            $this->toast(__('Only a live recitation of at least 90 seconds can give a short.'), 'error');

            return;
        }

        $clip = $queue->queueForTilawa($tilawa, Auth::user());

        $this->toast(__('Short queued. It appears in Make while it renders.'), undo: [$clip->id]);
    }

    /**
     * Open a recitation in the short editor, on a new draft.
     */
    public function editShort(int $tilawaId, ShortDrafts $drafts): void
    {
        $tilawa = Tilawa::query()->find($tilawaId);

        if ($tilawa === null || $tilawa->status !== 'active' || (int) $tilawa->duration < ShortEditor::MIN_LENGTH) {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return;
        }

        $this->picked = array_values(array_diff($this->ids($this->picked), [$tilawaId]));

        $this->redirectRoute('admin.make.shorts.edit', ['clip' => $drafts->start($tilawa, Auth::user())]);
    }

    /**
     * Open a draft for every picked recitation and start editing the first;
     * the editor moves on to the next draft after each short is made.
     */
    public function editPicked(ShortDrafts $drafts): void
    {
        $clips = Tilawa::query()
            ->whereIn('id', $this->ids($this->picked))
            ->where('status', 'active')
            ->orderBy('id')
            ->get()
            ->map(fn (Tilawa $tilawa) => $drafts->start($tilawa, Auth::user()));

        $this->picked = [];

        if ($clips->isEmpty()) {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return;
        }

        $this->redirectRoute('admin.make.shorts.edit', ['clip' => $clips->first()]);
    }

    /**
     * Cut a short from every picked recitation.
     */
    public function makePicked(AutoShortQueue $queue): void
    {
        $tilawat = Tilawa::query()->whereIn('id', $this->ids($this->picked))->get()->filter(fn (Tilawa $tilawa) => $queue->canQueueFor($tilawa));
        $clips = $tilawat->map(fn (Tilawa $tilawa) => $queue->queueForTilawa($tilawa, Auth::user()));

        $this->picked = [];

        if ($clips->isEmpty()) {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return;
        }

        $this->toast(
            trans_choice('{1} One short queued.|[2,*] :count shorts queued.', $clips->count()),
            undo: $clips->pluck('id')->all(),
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
     * Pick a week of shorts that keeps the feed varied: each pick goes to the
     * qari with the fewest shorts on their way out, no qari gets more than
     * three while others are left, recitations with no short yet come first
     * and a surah not cut into a short yet is preferred. Most played first.
     */
    public function suggestPicks(): void
    {
        $picked = $this->ids($this->picked);

        $pools = $this->pickQuery()
            ->whereNotIn('id', $picked)
            ->select(['id', 'qari_id', 'surah_number'])
            ->withCount('clips')
            ->orderBy('clips_count')
            ->orderByDesc('plays_count')
            ->orderBy('id')
            ->get()
            ->groupBy('qari_id');

        $load = $this->queuedPerQari();

        foreach (Tilawa::query()->whereIn('id', $picked)->pluck('qari_id') as $qariId) {
            $load[$qariId] = ($load[$qariId] ?? 0) + 1;
        }

        $usedSurahs = Tilawa::query()
            ->where(fn (Builder $q) => $q->whereHas('clips')->orWhereIn('id', $picked))
            ->whereNotNull('surah_number')
            ->pluck('surah_number')
            ->flip()
            ->all();

        $rank = $this->qaris->pluck('id')->flip();
        $added = [];
        $taken = [];

        while (count($added) < self::weekOfShorts() && $pools->isNotEmpty()) {
            $open = $pools->keys()->filter(fn ($id) => ($taken[$id] ?? 0) < self::SUGGEST_PER_QARI);
            $qariId = ($open->isEmpty() ? $pools->keys() : $open)->sortBy(fn ($id) => [$load[$id] ?? 0, $rank[$id] ?? PHP_INT_MAX])->first();
            $taken[$qariId] = ($taken[$qariId] ?? 0) + 1;
            $pool = $pools->get($qariId);
            $fewest = $pool->min('clips_count');
            $choice = $pool->first(fn (Tilawa $tilawa) => $tilawa->clips_count === $fewest && ! isset($usedSurahs[$tilawa->surah_number])) ?? $pool->first();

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
     * Take back shorts that were just queued, as long as no job has started
     * on them.
     *
     * @param  list<int|string>  $ids
     */
    #[On('shorts-undo-make')]
    public function undoMake(array $ids): void
    {
        $undone = VideoClip::query()
            ->whereIn('id', $this->ids($ids))
            ->where('status', 'pending')
            ->get()
            ->each(function (VideoClip $clip): void {
                $clip->deleteFiles();
                $clip->delete();
            })
            ->count();

        $this->toast(
            trans_choice('{0} Too late, it is already being made.|{1} Short taken back.|[2,*] :count shorts taken back.', $undone),
            $undone > 0 ? 'success' : 'error',
        );
    }

    // ── Make ───────────────────────────────────────────────────────

    /**
     * Make a short that failed, or got stuck, again.
     */
    public function retry(int $itemId): void
    {
        $clip = $this->clipOf($this->item($itemId));

        if (! self::canRetry($clip)) {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return;
        }

        $clip->requeue();
        $this->toast(__('Queued again.'));
    }

    public function retryFailed(): void
    {
        $clips = VideoClip::query()
            ->whereIn('id', $this->itemQuery()->inStage('failed')->pluck('subject_id'))
            ->with('tilawa')
            ->get()
            ->filter(fn (VideoClip $clip) => self::canRetry($clip));

        $clips->each->requeue();

        $this->toast(
            trans_choice('{0} Nothing to retry.|{1} One short queued again.|[2,*] :count shorts queued again.', $clips->count()),
            $clips->isEmpty() ? 'error' : 'success',
        );
    }

    /**
     * Drop a short still in Make. One being worked on is cancelled: the job
     * finishes on its own but finds the short gone and keeps nothing.
     */
    public function removeShort(int $itemId): void
    {
        $item = $this->item($itemId);
        $clip = $this->clipOf($item);

        if (! in_array($item->stage, ['make', 'failed'], true)) {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return;
        }

        $wasBusy = $clip->isBusy();

        $clip->deleteFiles();
        $clip->delete();

        if ($this->openId === $itemId) {
            $this->close();
        }

        $this->toast($wasBusy ? __('Short cancelled.') : __('Short removed.'));
    }

    // ── Review ─────────────────────────────────────────────────────

    public function approve(int $itemId, ContentActions $actions): void
    {
        $done = $actions->approve($this->item($itemId));

        $this->toast($done ? __('Approved. It is booked into the next free slot.') : __('That is not possible at this stage.'), $done ? 'success' : 'error');

        if ($done) {
            $this->selected = array_values(array_diff($this->ids($this->selected), [$itemId]));
        }

        if ($done && $this->openId === $itemId) {
            $this->open($itemId);
        }
    }

    public function approveSelected(ContentActions $actions): void
    {
        $approved = ContentItem::query()
            ->ofType('short')
            ->inStage('review')
            ->whereIn('id', $this->ids($this->selected))
            ->with('subject')
            ->get()
            ->filter(fn (ContentItem $item) => $actions->approve($item))
            ->count();

        $this->selected = [];
        $this->toast(
            trans_choice('{0} Nothing to approve.|{1} One short approved.|[2,*] :count shorts approved.', $approved),
            $approved > 0 ? 'success' : 'error',
        );
    }

    /**
     * Cut a fresh short from the same recitation and drop this one, for a
     * passage that did not work.
     */
    public function anotherPassage(int $itemId, AutoShortQueue $queue, ContentActions $actions): void
    {
        $item = $this->item($itemId);
        $clip = $this->clipOf($item);
        $tilawa = $clip->tilawa;

        if (! $clip->isAuto() || $tilawa === null || ! $queue->canQueueFor($tilawa) || $item->stage !== 'review' || ! $actions->discard($item)) {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return;
        }

        $queue->queueForTilawa($tilawa, Auth::user());

        if ($this->openId === $itemId) {
            $this->close();
        }

        $this->selected = array_values(array_diff($this->ids($this->selected), [$itemId]));
        $this->toast(__('Dropped. A short from another passage is on its way to Make.'));
    }

    public function confirmDiscard(int $itemId): void
    {
        $this->confirmingDiscardId = $itemId;
    }

    public function cancelDiscard(): void
    {
        $this->confirmingDiscardId = null;
    }

    public function discard(ContentActions $actions): void
    {
        if ($this->confirmingDiscardId === null) {
            return;
        }

        $itemId = $this->confirmingDiscardId;
        $this->confirmingDiscardId = null;

        $done = $actions->discard($this->item($itemId));

        if ($done && $this->openId === $itemId) {
            $this->close();
        }

        $this->selected = array_values(array_diff($this->ids($this->selected), [$itemId]));
        $this->toast($done ? __('Short deleted.') : __('That is not possible at this stage.'), $done ? 'success' : 'error');
    }

    public function backToReview(int $itemId, ContentActions $actions): void
    {
        $done = $actions->sendBack($this->item($itemId));

        $this->toast($done ? __('Moved back to Review.') : __('That is not possible at this stage.'), $done ? 'success' : 'error');

        if ($done && $this->openId === $itemId) {
            $this->close();
        }
    }

    // ── Review player ──────────────────────────────────────────────

    public function openPlayer(?int $itemId = null): void
    {
        $this->close();
        $this->playingId = $itemId ?? ($this->reviewIds[0] ?? null);
        unset($this->playerItem);
    }

    public function closePlayer(): void
    {
        $this->playingId = null;
    }

    public function playNext(): void
    {
        $this->playingId = $this->neighbour(1);
        unset($this->playerItem);
    }

    public function playPrevious(): void
    {
        $this->playingId = $this->neighbour(-1);
        unset($this->playerItem);
    }

    /**
     * The player's moves name the short they were pressed on, so a key held
     * down or pressed twice never lands on the next short unseen.
     */
    public function playerApprove(int $itemId, ContentActions $actions): void
    {
        if ($itemId !== $this->playingId) {
            return;
        }

        $next = $this->neighbour(1, wrap: false);
        $done = $actions->approve($this->item($this->playingId));

        $this->advancePlayer($done, $next, __('Approved.'));
    }

    public function playerDiscard(int $itemId, ContentActions $actions): void
    {
        if ($itemId !== $this->playingId) {
            return;
        }

        $next = $this->neighbour(1, wrap: false);
        $done = $actions->discard($this->item($this->playingId));

        $this->advancePlayer($done, $next, __('Short deleted.'));
    }

    public function playerAnotherPassage(int $itemId, AutoShortQueue $queue, ContentActions $actions): void
    {
        if ($itemId !== $this->playingId) {
            return;
        }

        $next = $this->neighbour(1, wrap: false);
        $item = $this->item($this->playingId);
        $clip = $this->clipOf($item);
        $tilawa = $clip->tilawa;
        $done = $clip->isAuto() && $tilawa !== null && $queue->canQueueFor($tilawa) && $actions->discard($item);

        if ($done) {
            $queue->queueForTilawa($tilawa, Auth::user());
        }

        $this->advancePlayer($done, $next, __('Dropped. A short from another passage is on its way to Make.'));
    }

    // ── Posting ────────────────────────────────────────────────────

    /**
     * Record that the open short went out on a channel: scheduled on the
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

        $link = $this->links[$channel] ?? null;
        $goesLiveAt = $now ? null : CarbonImmutable::parse($this->times[$channel], app(ShortDesk::class)->timezone());
        $done = $actions->markPosted($item, $channel, $link, $goesLiveAt, Auth::id());

        if ($done && $channel === 'tiktok' && filled($link)) {
            $this->clipOf($item)->update(['tiktok_url' => trim($link)]);
        }

        $this->toast($done ? __('Marked as posted.') : __('That is not possible at this stage.'), $done ? 'success' : 'error');

        if ($done) {
            $this->open($item->id, keepStage: true);
        }
    }

    public function saveLink(string $channel, ContentActions $actions): void
    {
        $this->validate(["links.$channel" => ['required', 'url', 'max:2048']], [], ["links.$channel" => __('link')]);

        $item = $this->item((int) $this->openId);
        $done = $actions->saveLink($item, $channel, $this->links[$channel]);

        if ($done && $channel === 'tiktok') {
            $this->clipOf($item)->update(['tiktok_url' => trim($this->links[$channel])]);
        }

        $this->toast($done ? __('Link saved.') : __('That is not possible at this stage.'), $done ? 'success' : 'error');
    }

    public function unmarkPosted(string $channel, ContentActions $actions): void
    {
        $item = $this->item((int) $this->openId);
        $done = $actions->unmarkPosted($item, $channel);

        if ($done && $channel === 'tiktok') {
            $this->clipOf($item)->update(['tiktok_url' => null]);
        }

        $this->toast($done ? __('Undone.') : __('That is not possible at this stage.'), $done ? 'success' : 'error');

        if ($done) {
            $this->open($item->id, keepStage: true);
        }
    }

    /**
     * Open the folder holding the rendered short, with the file selected, so
     * it can be dragged into the platform's uploader.
     */
    public function revealVideo(int $itemId, ShortDesk $desk): void
    {
        $absolutePath = $desk->videoPath($this->clipOf($this->item($itemId)));

        abort_if($absolutePath === null, 404);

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
        $item = ContentItem::query()->ofType('short')->with(['subject', 'deliveries'])->find($itemId);

        if ($item === null || ! $item->subject instanceof VideoClip) {
            $this->close();

            return;
        }

        $this->openId = $item->id;
        $this->playingId = null;

        if (! $keepStage) {
            $this->stage = $item->stage === 'failed' ? 'make' : $item->stage;
        }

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
        return view('livewire.admin.shorts', [
            'desk' => app(ShortDesk::class),
            'timezone' => app(ShortDesk::class)->timezone(),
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
            ->ofType('short')
            ->whereHasMorph('subject', [VideoClip::class])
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
            ->where('status', 'active')
            ->where('duration', '>=', AutoShortQueue::MIN_TILAWA_SECONDS)
            ->when($byQari && $this->qari, fn (Builder $q) => $q->where('qari_id', $this->qari))
            ->when($needle !== '', fn (Builder $q) => $q->where(function (Builder $q) use ($needle): void {
                $q->whereLike('title_ar', "%{$needle}%")
                    ->orWhereHas('qari', fn (Builder $q) => $q->whereLike('name_ar', "%{$needle}%")->orWhereLike('name_en', "%{$needle}%"));
            }));
    }

    /**
     * How many shorts of each qari are still on their way out.
     *
     * @return array<int, int>
     */
    private function queuedPerQari(): array
    {
        return ContentItem::query()
            ->ofType('short')
            ->whereIn('stage', self::QUEUED)
            ->whereNotNull('qari_id')
            ->selectRaw('qari_id, count(*) as total')
            ->groupBy('qari_id')
            ->pluck('total', 'qari_id')
            ->map(fn ($total) => (int) $total)
            ->all();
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
     * The short before or after the one in the player, among those waiting
     * for review. Wraps around unless told not to.
     */
    private function neighbour(int $step, bool $wrap = true): ?int
    {
        $ids = $this->reviewIds;

        if ($ids === []) {
            return null;
        }

        $at = array_search($this->playingId, $ids, true);

        if ($at === false) {
            return $ids[0];
        }

        $index = $at + $step;

        if ($index >= 0 && $index < count($ids)) {
            return $ids[$index];
        }

        if ($wrap) {
            return $ids[($index + count($ids)) % count($ids)];
        }

        return array_values(array_diff($ids, [$this->playingId]))[0] ?? null;
    }

    private function advancePlayer(bool $done, ?int $next, string $message): void
    {
        if (! $done) {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return;
        }

        $this->selected = array_values(array_diff($this->ids($this->selected), [(int) $this->playingId]));
        $this->playingId = $next;
        $this->toast($next === null ? __('All caught up. Nothing left to review.') : $message);
    }

    /**
     * The planned slot, as the form's local time, for every channel the short
     * has not gone out on yet. Left empty when the slot has already passed.
     *
     * @return array<string, string>
     */
    private function plannedTimes(ContentItem $item): array
    {
        if ($item->stage !== 'ready') {
            return [];
        }

        $slot = $this->plannedSlots->get($item->id);

        if ($slot === null || $slot->isPast()) {
            return [];
        }

        return $this->channels
            ->reject(fn (Channel $channel) => $item->deliveryTo($channel->key)?->isPosted())
            ->mapWithKeys(fn (Channel $channel) => [$channel->key => $slot->format('Y-m-d\TH:i')])
            ->all();
    }

    private function item(int $itemId): ContentItem
    {
        return ContentItem::query()->ofType('short')->with(['subject', 'deliveries'])->findOrFail($itemId);
    }

    private function clipOf(ContentItem $item): VideoClip
    {
        abort_unless($item->subject instanceof VideoClip, 404);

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
        unset($this->counts, $this->pickList, $this->pickQaris, $this->pickedTilawat, $this->items, $this->plannedSlots, $this->missingCount, $this->isWorking, $this->openItem, $this->reviewIds, $this->playerItem);
    }

    /**
     * @param  list<int>|null  $undo  shorts the toast offers to take back
     */
    private function toast(string $message, string $tone = 'success', ?array $undo = null): void
    {
        $this->forget();

        $action = $undo === null || $undo === [] ? null : [
            'label' => __('Undo'),
            'event' => 'shorts-undo-make',
            'params' => ['ids' => array_values($undo)],
        ];

        $this->dispatch('admin-toast', message: $message, tone: $tone, action: $action);
    }
}
