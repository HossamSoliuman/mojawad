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

    private const PAGE = 24;

    #[Url(except: '')]
    public string $stage = '';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: null)]
    public ?int $qari = null;

    #[Url(except: false)]
    public bool $missing = false;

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

    public bool $cardAnimatePhoto = true;

    public bool $cardAnimateText = true;

    /** @var array<string, string> */
    public array $links = [];

    /** @var array<string, string> */
    public array $times = [];

    public ?int $confirmingSendBackId = null;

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
     * Recitations not yet made into a long video.
     *
     * @return EloquentCollection<int, Tilawa>
     */
    #[Computed]
    public function pickList(): EloquentCollection
    {
        return $this->pickQuery()
            ->with('qari')
            ->latest()
            ->latest('id')
            ->limit($this->limit + 1)
            ->get();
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
                ->orderByDesc('stage_changed_at')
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
                ->orderByDesc('stage_changed_at')
                ->orderByDesc('id')
                ->limit($this->limit + 1)
                ->get(),
            default => $query->orderByDesc('stage_changed_at')->orderByDesc('id')->limit($this->limit + 1)->get(),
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
        ], [
            'animatePreview' => true,
            'animatePhoto' => $this->cardAnimatePhoto,
            'animateText' => $this->cardAnimateText,
        ]);
    }

    // ── Navigation ─────────────────────────────────────────────────

    public function selectStage(string $stage): void
    {
        abort_unless(in_array($stage, self::STAGES, true), 404);

        $this->stage = $stage;
        $this->limit = self::PAGE;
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

    public function add(int $tilawaId, ContentActions $actions): void
    {
        $actions->startLongVideo(Tilawa::query()->findOrFail($tilawaId));

        $this->picked = array_values(array_diff($this->ids($this->picked), [$tilawaId]));
        $this->toast(__('Added to Make.'));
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
        $this->toast(trans_choice('{1} One recitation added.|[2,*] :count recitations added.', $tilawat->count()));
    }

    /**
     * Pick every recitation on the list, or clear the picks when all are picked.
     */
    public function togglePickAll(): void
    {
        $visible = $this->pickList->take($this->limit)->pluck('id')->all();

        $this->picked = array_diff($visible, $this->ids($this->picked)) === [] ? [] : $visible;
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
        $item = $this->item($itemId);
        $tilawa = $this->tilawaOf($item);

        if ($tilawa->production_stage !== 'preparing' || $tilawa->brand_status === 'processing' || $item->deliveries()->exists()) {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return;
        }

        $tilawa->update([
            'production_stage' => null,
            'brand_status' => $tilawa->brand_status === 'failed' ? 'none' : $tilawa->brand_status,
            'brand_error' => null,
        ]);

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

        if ($done && $this->openId === $itemId) {
            $this->open($itemId);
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
        $this->cardAnimatePhoto = $data['animate_photo'];
        $this->cardAnimateText = $data['animate_text'];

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
                $q->where('title', 'like', "%{$needle}%")
                    ->orWhereHas('qari', fn (Builder $q) => $q->where('name_ar', 'like', "%{$needle}%")->orWhere('name_en', 'like', "%{$needle}%"));
            }));
    }

    /**
     * @return Builder<Tilawa>
     */
    private function pickQuery(): Builder
    {
        $needle = trim($this->search);

        return Tilawa::query()
            ->whereNull('production_stage')
            ->whereDoesntHave('longVideo')
            ->when($this->qari, fn (Builder $q, int $qari) => $q->where('qari_id', $qari))
            ->when($needle !== '', fn (Builder $q) => $q->where(function (Builder $q) use ($needle): void {
                $q->where('title_ar', 'like', "%{$needle}%")
                    ->orWhereHas('qari', fn (Builder $q) => $q->where('name_ar', 'like', "%{$needle}%")->orWhere('name_en', 'like', "%{$needle}%"));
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
            'animate_photo' => $this->cardAnimatePhoto,
            'animate_text' => $this->cardAnimateText,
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
        unset($this->counts, $this->pickList, $this->items, $this->plannedSlots, $this->missingCount, $this->notRenderedCount, $this->hasRendering, $this->openItem, $this->cardPreview);
    }

    private function toast(string $message, string $tone = 'success'): void
    {
        $this->forget();
        $this->dispatch('admin-toast', message: $message, tone: $tone);
    }
}
