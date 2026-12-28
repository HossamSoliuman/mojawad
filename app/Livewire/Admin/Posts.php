<?php

namespace App\Livewire\Admin;

use App\Jobs\PublishFacebookPost;
use App\Livewire\Admin\Concerns\DeletesFromChannel;
use App\Livewire\Admin\Concerns\ManagesSlot;
use App\Models\Channel;
use App\Models\ContentItem;
use App\Models\FacebookCampaign;
use App\Models\FacebookPost;
use App\Models\Tilawa;
use App\Services\ContentActions;
use App\Services\ContentSpine;
use App\Services\FacebookPostPublisher;
use App\Services\PostDesk;
use App\Services\PostWriter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * The whole life of a post on one page: write it (by hand or with AI) and
 * give it an image, read it and decide, post it on its planned slot and
 * follow it once it is out. Every stage is a tab; a side panel holds the
 * work on one post and a reader runs through the review.
 */
class Posts extends Component
{
    use DeletesFromChannel;
    use ManagesSlot;
    use WithFileUploads;

    public const STAGES = ['make', 'review', 'ready', 'scheduled', 'live'];

    /** @var array<string, string> */
    public const STAGE_ICONS = [
        'make' => 'fa-solid fa-pen-nib',
        'review' => 'fa-solid fa-eye',
        'ready' => 'fa-solid fa-paper-plane',
        'scheduled' => 'fa-solid fa-calendar-check',
        'live' => 'fa-solid fa-tower-broadcast',
    ];

    /** Where Facebook folds a post behind "See more". */
    public const FOLD = 125;

    /**
     * The writing fields whose hand edits are worth teaching the writer.
     *
     * @var array<string, string>
     */
    private const LESSON_FIELDS = [
        'title' => 'Internal title',
        'category' => 'Category',
        'length' => 'Post length',
        'hook' => 'Hook',
        'body' => 'Post body',
        'cta' => 'Call to action',
        'hashtags' => 'Hashtags',
        'image_prompt' => 'Image prompt',
        'alt_text' => 'Alt text',
    ];

    private const PAGE = 24;

    #[Url(except: '')]
    public string $stage = '';

    #[Url(except: '')]
    public string $search = '';

    #[Url(as: 'category', except: '')]
    public string $categoryFilter = '';

    #[Url(except: false)]
    public bool $missing = false;

    #[Url(as: 'item', except: null)]
    public ?int $openId = null;

    public int $limit = self::PAGE;

    /** @var list<int|string> */
    public array $selected = [];

    /** A new post is being written in the panel. */
    public bool $composing = false;

    /** The panel of an approved post shows the editor instead of posting. */
    public bool $editing = false;

    /**
     * The post in the panel's editor.
     *
     * @var array{title: string, category: string, length: string, hook: string, body: string, cta: string, hashtags: string, image_prompt: string, alt_text: string, review_notes: string, tilawa_id: ?int, lesson: string}
     */
    public array $draft = [];

    /** @var TemporaryUploadedFile|null */
    public $image = null;

    /** @var array<string, string> */
    public array $links = [];

    /** @var array<string, string> */
    public array $times = [];

    /** The post the review reader is showing. */
    public ?int $readingId = null;

    public ?int $confirmingDiscardId = null;

    public ?int $confirmingPublishId = null;

    public bool $showWriter = false;

    public string $writerCategory = '';

    public string $writerTopic = '';

    public ?int $writerTilawaId = null;

    public bool $showBrief = false;

    /** @var array{goal: string, audience: string, tone: string, hashtags: string, instructions: string, lessons: string} */
    public array $brief = [];

    public function mount(ContentSpine $spine): void
    {
        $spine->settleDue();

        if ($this->stage === 'failed') {
            $this->stage = 'ready';
        }

        if ($this->openId !== null) {
            $this->open($this->openId);
        }

        if (! in_array($this->stage, self::STAGES, true)) {
            $this->stage = $this->defaultStage();
        }

        $new = request()->integer('new');

        if (request()->has('new')) {
            $this->newPost($new > 0 ? $new : null);
        }
    }

    public static function stageName(string $stage): string
    {
        return match ($stage) {
            'make' => __('Write'),
            'ready' => __('To post'),
            default => ContentItem::stageName($stage),
        };
    }

    /**
     * Every category a post can take, the known ones first.
     *
     * @return array<string, array{label: string, icon: string, color: string}>
     */
    public static function categories(): array
    {
        $known = collect(FacebookPost::CATEGORIES);

        $used = FacebookPost::query()
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->pluck('category')
            ->reject(fn (string $key) => $known->has($key))
            ->mapWithKeys(fn (string $key) => [$key => FacebookPost::categoryMeta($key)]);

        return $known->merge($used)->all();
    }

    /**
     * The post's text length, as counted by the platform.
     */
    public static function length(FacebookPost $post): int
    {
        return mb_strlen($post->publishText());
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
            'make' => (int) ($byStage['make'] ?? 0),
            'review' => (int) ($byStage['review'] ?? 0),
            'ready' => (int) ($byStage['ready'] ?? 0) + (int) ($byStage['failed'] ?? 0),
            'scheduled' => (int) ($byStage['scheduled'] ?? 0),
            'live' => (int) ($byStage['live'] ?? 0),
            'failed' => (int) ($byStage['failed'] ?? 0),
        ];
    }

    /**
     * Drafts still waiting for an image, across the whole Write tab.
     */
    #[Computed]
    public function needImageCount(): int
    {
        return $this->itemQuery()
            ->inStage('make')
            ->with('subject')
            ->get()
            ->filter(fn (ContentItem $item) => $item->subject instanceof FacebookPost && ! $item->subject->hasImage())
            ->count();
    }

    /**
     * The posts of the open stage, in the order they are worked on.
     *
     * @return Collection<int, ContentItem>
     */
    #[Computed]
    public function items(): Collection
    {
        $query = $this->itemQuery()->with(['subject.tilawa.qari', 'deliveries']);

        return match ($this->stage) {
            'make' => $query->inStage('make')->orderByRaw('stage_changed_at desc nulls last')->orderByDesc('id')->limit($this->limit + 1)->get(),
            'review' => $query->inStage('review')->orderByRaw('stage_changed_at asc nulls first')->orderBy('id')->limit($this->limit + 1)->get(),
            'ready' => $query->whereIn('stage', ['ready', 'failed'])->get()
                ->sortBy(fn (ContentItem $item) => [$item->stage === 'failed' ? 0 : 1, $this->plannedSlots->get($item->id) ?? CarbonImmutable::create(9999)])
                ->values()
                ->take($this->limit + 1),
            'scheduled' => $query->inStage('scheduled')->get()
                ->sortBy(fn (ContentItem $item) => $item->deliveries->map->goesOutAt()->filter()->min())
                ->values()
                ->take($this->limit + 1),
            default => $query->inStage('live')
                ->when($this->missing, fn (Builder $q) => app(PostDesk::class)->scopeMissingChannel($q))
                ->orderByRaw('stage_changed_at desc nulls last')
                ->orderByDesc('id')
                ->limit($this->limit + 1)
                ->get(),
        };
    }

    /**
     * Each approved post's planned slot, keyed by content item id.
     *
     * @return Collection<int, CarbonImmutable>
     */
    #[Computed]
    public function plannedSlots(): Collection
    {
        return app(PostDesk::class)->slots();
    }

    #[Computed]
    public function missingCount(): int
    {
        if (app(PostDesk::class)->manualChannels()->count() < 2) {
            return 0;
        }

        return app(PostDesk::class)->scopeMissingChannel($this->itemQuery()->inStage('live'))->count();
    }

    /**
     * The manual channels posts go out on.
     *
     * @return EloquentCollection<int, Channel>
     */
    #[Computed]
    public function channels(): EloquentCollection
    {
        return Channel::query()->active()->ordered()->get()
            ->filter(fn (Channel $channel) => $channel->accepts('post') && ! $channel->isAuto())
            ->values();
    }

    #[Computed]
    public function openItem(): ?ContentItem
    {
        return $this->openId === null
            ? null
            : ContentItem::query()->ofType('post')->with(['subject.tilawa.qari', 'deliveries'])->find($this->openId);
    }

    /**
     * The recitation a new post is being written for.
     */
    #[Computed]
    public function draftTilawa(): ?Tilawa
    {
        $id = $this->draft['tilawa_id'] ?? null;

        return $id ? Tilawa::query()->with('qari')->find($id) : null;
    }

    #[Computed]
    public function writerTilawa(): ?Tilawa
    {
        return $this->writerTilawaId ? Tilawa::query()->with('qari')->find($this->writerTilawaId) : null;
    }

    /**
     * The posts waiting for review, in the order the reader runs through them.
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
    public function readerItem(): ?ContentItem
    {
        if ($this->readingId === null) {
            return null;
        }

        $item = ContentItem::query()->ofType('post')->inStage('review')->with('subject.tilawa.qari')->find($this->readingId);

        return $item?->subject instanceof FacebookPost ? $item : null;
    }

    #[Computed]
    public function campaign(): ?FacebookCampaign
    {
        return FacebookCampaign::query()->active()->orderBy('id')->first()
            ?? FacebookCampaign::query()->orderBy('id')->first();
    }

    #[Computed]
    public function facebookConnected(): bool
    {
        return FacebookPostPublisher::enabled();
    }

    #[Computed]
    public function writerEnabled(): bool
    {
        return PostWriter::enabled();
    }

    // ── Navigation ─────────────────────────────────────────────────

    public function selectStage(string $stage): void
    {
        abort_unless(in_array($stage, self::STAGES, true), 404);

        $this->stage = $stage;
        $this->limit = self::PAGE;
        $this->selected = [];
    }

    public function updatedSearch(): void
    {
        $this->limit = self::PAGE;
    }

    public function updatedCategoryFilter(): void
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

    // ── Writing ────────────────────────────────────────────────────

    /**
     * Open the panel on a new, empty post, written for a recitation when one
     * is given.
     */
    #[On('posts-new')]
    public function newPost(?int $tilawaId = null): void
    {
        $this->close();
        $this->closeReader();

        $this->composing = true;
        $this->stage = 'make';
        $this->draft = $this->emptyDraft();
        $this->draft['tilawa_id'] = $tilawaId !== null && Tilawa::query()->whereKey($tilawaId)->exists() ? $tilawaId : null;
        $this->draft['category'] = $this->categoryFilter !== '' ? $this->categoryFilter : (string) array_key_first(FacebookPost::CATEGORIES);
    }

    /**
     * Keep the post in the editor. A new post starts in Write; with
     * `$toReview` a draft moves on to Review and the next draft opens.
     */
    public function save(bool $toReview = false): void
    {
        $isNew = $this->composing;
        $draftOrder = $toReview ? $this->draftIds() : [];
        $post = $this->persist();

        if ($toReview && $post->status === 'draft') {
            $post->update(['status' => 'ready']);
        }

        $item = app(ContentSpine::class)->syncPost($post->refresh());

        if ($toReview) {
            $next = $this->nextIn($draftOrder, $item->id);
            $this->toast($next ? __('Sent to Review. Here is the next draft.') : __('Sent to Review.'));

            $next ? $this->open($next) : $this->close();

            return;
        }

        $this->toast($isNew ? __('Post saved in Write.') : __('Post saved.'));
        $this->open($item->id, keepStage: ! $isNew);
    }

    /**
     * Keep the edits of a post in Review and approve it in one go.
     */
    public function saveAndApprove(ContentActions $actions): void
    {
        $post = $this->persist();
        $item = app(ContentSpine::class)->syncPost($post->refresh());
        $done = $actions->approve($item);

        $this->toast($done ? __('Approved. It is planned into the next free slot.') : __('That is not possible at this stage.'), $done ? 'success' : 'error');
        $this->open($item->id);
    }

    /**
     * Write the editor's fields to the post (a new one when composing), with
     * the image held for it, and keep what the edits teach the writer.
     */
    private function persist(): FacebookPost
    {
        $this->validate($this->draftRules(), [], $this->draftAttributes());

        $post = $this->composing ? null : $this->postOf($this->item((int) $this->openId));
        $isNew = $post === null;
        $campaign = $this->campaign ?? FacebookCampaign::query()->create([
            'name' => config('app.name'),
            'slug' => Str::slug((string) config('app.name')) ?: 'mojawad',
            'is_active' => true,
            'created_by' => Auth::id(),
        ]);

        $post ??= new FacebookPost([
            'facebook_campaign_id' => $campaign->id,
            'status' => 'draft',
            'aspect_ratio' => '4:5',
            'created_by' => Auth::id(),
        ]);

        $post->fill([
            'tilawa_id' => $this->draft['tilawa_id'] ?: null,
            'title' => trim($this->draft['title']) ?: Str::limit(trim($this->draft['hook']), 120, ''),
            'category' => filled($this->draft['category']) ? Str::snake(trim($this->draft['category'])) : null,
            'length' => $this->draft['length'],
            'hook' => trim($this->draft['hook']),
            'body' => trim($this->draft['body']),
            'cta' => $this->nullable($this->draft['cta']),
            'hashtags' => $this->hashtags($this->draft['hashtags']),
            'image_prompt' => $this->nullable($this->draft['image_prompt']),
            'alt_text' => $this->nullable($this->draft['alt_text']),
            'review_notes' => $this->nullable($this->draft['review_notes']),
        ]);

        $lesson = $isNew ? null : $this->editLesson($post, $this->draft['lesson'] ?? '');

        $post->save();

        if ($this->image instanceof TemporaryUploadedFile) {
            $post->storeImage($this->image);
            $this->image = null;
        }

        if ($lesson !== null) {
            $post->campaign?->recordEditLesson($lesson);
        }

        $this->composing = false;

        return $post;
    }

    /**
     * An image chosen, dropped or pasted is kept on the spot for a post that
     * exists, and held until the first save for a new one.
     */
    public function updatedImage(): void
    {
        $this->validate(['image' => ['image', 'max:15360']], [], ['image' => __('image')]);

        if ($this->composing || $this->openId === null) {
            return;
        }

        $post = $this->postOf($this->item($this->openId));
        $post->storeImage($this->image);
        $this->image = null;

        $this->toast(__('Image added.'));
    }

    public function removeImage(): void
    {
        if ($this->composing || $this->openId === null) {
            $this->image = null;

            return;
        }

        $post = $this->postOf($this->item($this->openId));
        $post->deleteOwnImage();
        $post->update(['image_file' => null]);

        $this->toast(__('Image removed.'));
    }

    public function sendToReview(int $itemId): void
    {
        $post = $this->postOf($this->item($itemId));

        if ($post->status !== 'draft') {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return;
        }

        $post->update(['status' => 'ready']);
        $this->toast(__('Sent to Review.'));
    }

    /**
     * Take a post out of Review to keep working on it.
     */
    public function backToWrite(int $itemId): void
    {
        $post = $this->postOf($this->item($itemId));

        if ($post->status !== 'ready') {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return;
        }

        $post->update(['status' => 'draft']);

        if ($this->openId === $itemId) {
            $this->open($itemId);
        }

        $this->toast(__('Moved back to Write.'));
    }

    public function editApproved(): void
    {
        $this->editing = true;
    }

    public function stopEditing(): void
    {
        $this->editing = false;

        if ($this->openId !== null) {
            $this->open($this->openId, keepStage: true);
        }
    }

    // ── Write with AI ──────────────────────────────────────────────

    public function openWriter(?int $tilawaId = null): void
    {
        $this->resetValidation();
        $this->writerCategory = $this->categoryFilter !== '' && isset(FacebookPost::CATEGORIES[$this->categoryFilter])
            ? $this->categoryFilter
            : ($this->writerCategory ?: (string) array_key_first(FacebookPost::CATEGORIES));
        $this->writerTopic = '';
        $this->writerTilawaId = $tilawaId;
        $this->showWriter = true;
    }

    public function closeWriter(): void
    {
        $this->showWriter = false;
        $this->writerTilawaId = null;
        $this->resetValidation();
    }

    /**
     * Have the writer draft a post, then open it in the panel.
     */
    public function write(PostWriter $writer): void
    {
        $this->validate([
            'writerCategory' => ['required', 'string', 'max:100'],
            'writerTopic' => ['nullable', 'string', 'max:1000'],
        ], [], ['writerCategory' => __('Category'), 'writerTopic' => __('Topic')]);

        if (! PostWriter::enabled()) {
            $this->addError('writerTopic', __('Add the Gemini key before writing with AI.'));

            return;
        }

        set_time_limit(180);

        try {
            $post = $writer->write($this->writerCategory, $this->nullable($this->writerTopic), $this->writerTilawa, Auth::id());
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('writerTopic', __('The writer could not finish: :error', ['error' => Str::limit($exception->getMessage(), 200)]));

            return;
        }

        $this->showWriter = false;
        $this->writerTilawaId = null;

        $item = app(ContentSpine::class)->syncPost($post);
        $this->stage = 'make';
        $this->open($item->id);
        $this->toast(__('Draft written. Read it, then give it an image.'));
    }

    // ── Brief ──────────────────────────────────────────────────────

    public function openBrief(): void
    {
        $campaign = $this->campaign;

        $this->brief = [
            'goal' => (string) $campaign?->goal,
            'audience' => (string) $campaign?->audience,
            'tone' => (string) $campaign?->tone,
            'hashtags' => (string) $campaign?->core_hashtags,
            'instructions' => $campaign?->postInstructions() ?? FacebookCampaign::defaultPostInstructions(),
            'lessons' => (string) $campaign?->edit_lessons,
        ];

        $this->resetValidation();
        $this->showBrief = true;
    }

    public function closeBrief(): void
    {
        $this->showBrief = false;
        $this->resetValidation();
    }

    public function saveBrief(): void
    {
        $this->validate([
            'brief.goal' => ['nullable', 'string', 'max:5000'],
            'brief.audience' => ['nullable', 'string', 'max:3000'],
            'brief.tone' => ['nullable', 'string', 'max:5000'],
            'brief.hashtags' => ['nullable', 'string', 'max:1000'],
            'brief.instructions' => ['nullable', 'string', 'max:50000'],
            'brief.lessons' => ['nullable', 'string', 'max:50000'],
        ]);

        $campaign = $this->campaign ?? new FacebookCampaign([
            'name' => config('app.name'),
            'slug' => Str::slug((string) config('app.name')) ?: 'mojawad',
            'is_active' => true,
            'created_by' => Auth::id(),
        ]);

        $campaign->fill([
            'goal' => $this->nullable($this->brief['goal']),
            'audience' => $this->nullable($this->brief['audience']),
            'tone' => $this->nullable($this->brief['tone']),
            'core_hashtags' => $this->hashtags($this->brief['hashtags']),
            'post_instructions' => $this->nullable($this->brief['instructions']),
            'edit_lessons' => $this->nullable($this->brief['lessons']),
        ])->save();

        unset($this->campaign);
        $this->showBrief = false;
        $this->toast(__('Brief saved.'));
    }

    // ── Review ─────────────────────────────────────────────────────

    public function approve(int $itemId, ContentActions $actions): void
    {
        $done = $actions->approve($this->item($itemId));

        $this->toast($done ? __('Approved. It is planned into the next free slot.') : __('That is not possible at this stage.'), $done ? 'success' : 'error');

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
            ->ofType('post')
            ->inStage('review')
            ->whereIn('id', $this->ids($this->selected))
            ->with('subject')
            ->get()
            ->filter(fn (ContentItem $item) => $actions->approve($item))
            ->count();

        $this->selected = [];
        $this->toast(
            trans_choice('{0} Nothing to approve.|{1} One post approved.|[2,*] :count posts approved.', $approved),
            $approved > 0 ? 'success' : 'error',
        );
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
        $this->toast($done ? __('Post deleted.') : __('That is not possible at this stage.'), $done ? 'success' : 'error');
    }

    public function backToReview(int $itemId, ContentActions $actions): void
    {
        $done = $actions->sendBack($this->item($itemId));

        $this->toast($done ? __('Moved back to Review.') : __('That is not possible at this stage.'), $done ? 'success' : 'error');

        if ($done && $this->openId === $itemId) {
            $this->close();
        }
    }

    // ── Review reader ──────────────────────────────────────────────

    public function openReader(?int $itemId = null): void
    {
        $this->close();
        $this->readingId = $itemId ?? ($this->reviewIds[0] ?? null);
        unset($this->readerItem);
    }

    public function closeReader(): void
    {
        $this->readingId = null;
    }

    public function readNext(): void
    {
        $this->readingId = $this->neighbour(1);
        unset($this->readerItem);
    }

    public function readPrevious(): void
    {
        $this->readingId = $this->neighbour(-1);
        unset($this->readerItem);
    }

    /**
     * The reader's moves name the post they were pressed on, so a key held
     * down or pressed twice never lands on the next post unseen.
     */
    public function readerApprove(int $itemId, ContentActions $actions): void
    {
        if ($itemId !== $this->readingId) {
            return;
        }

        $next = $this->neighbour(1, wrap: false);
        $done = $actions->approve($this->item($itemId));

        $this->advanceReader($done, $next, __('Approved.'));
    }

    public function readerDiscard(int $itemId, ContentActions $actions): void
    {
        if ($itemId !== $this->readingId) {
            return;
        }

        $next = $this->neighbour(1, wrap: false);
        $done = $actions->discard($this->item($itemId));

        $this->advanceReader($done, $next, __('Post deleted.'));
    }

    public function readerBackToWrite(int $itemId): void
    {
        if ($itemId !== $this->readingId) {
            return;
        }

        $next = $this->neighbour(1, wrap: false);
        $post = $this->postOf($this->item($itemId));
        $done = $post->status === 'ready' && $post->update(['status' => 'draft']);

        $this->advanceReader($done, $next, __('Moved back to Write.'));
    }

    /**
     * Leave the reader for the panel's editor on the post being read.
     */
    public function readerEdit(int $itemId): void
    {
        $this->readingId = null;
        $this->open($itemId);
    }

    // ── Posting ────────────────────────────────────────────────────

    /**
     * Record that the open post went out on a channel: scheduled on the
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

        $goesLiveAt = $now ? null : CarbonImmutable::parse($this->times[$channel], app(PostDesk::class)->timezone());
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

    public function confirmPublish(int $itemId): void
    {
        $this->confirmingPublishId = $itemId;
    }

    /**
     * The slot box offers to post at once: a post goes out inside the request,
     * so it has its own confirmation.
     */
    public function confirmPostNow(int $itemId, string $channel): void
    {
        $this->confirmPublish($itemId);
    }

    public function cancelPublish(): void
    {
        $this->confirmingPublishId = null;
    }

    /**
     * Publish the post on the Facebook page right now, through the page API.
     */
    public function publishNow(): void
    {
        if ($this->confirmingPublishId === null) {
            return;
        }

        $item = $this->item($this->confirmingPublishId);
        $post = $this->postOf($item);
        $this->confirmingPublishId = null;

        if ($post->isLive() || $item->approved_at === null) {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return;
        }

        if (! FacebookPostPublisher::enabled()) {
            $this->toast(__('Add the Facebook page id and access token before publishing.'), 'error');

            return;
        }

        set_time_limit(180);
        $post->update(['publish_attempted_at' => now(), 'publish_error' => null]);

        try {
            PublishFacebookPost::dispatchSync($post->id);
        } catch (Throwable $exception) {
            report($exception);
            $this->toast(__('Facebook refused the post: :error', ['error' => Str::limit($exception->getMessage(), 160)]), 'error');
            $this->open($item->id, keepStage: true);

            return;
        }

        $this->toast(__('Published on the Facebook page.'));
        $this->open($item->id);
    }

    /**
     * Open the folder holding the post's image, with the file selected, so it
     * can be dragged into the platform.
     */
    public function revealImage(int $itemId, PostDesk $desk): void
    {
        $absolutePath = $desk->imagePath($this->postOf($this->item($itemId)));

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
        $item = ContentItem::query()->ofType('post')->with(['subject', 'deliveries'])->find($itemId);

        if ($item === null || ! $item->subject instanceof FacebookPost) {
            $this->close();

            return;
        }

        $post = $item->subject;

        $this->openId = $item->id;
        $this->composing = false;
        $this->editing = false;
        $this->readingId = null;
        $this->image = null;

        if (! $keepStage) {
            $this->stage = $item->stage === 'failed' ? 'ready' : $item->stage;
        }

        $this->draft = [
            'title' => (string) $post->title,
            'category' => (string) $post->category,
            'length' => $post->length,
            'hook' => (string) $post->hook,
            'body' => (string) $post->body,
            'cta' => (string) $post->cta,
            'hashtags' => (string) $post->hashtags,
            'image_prompt' => (string) $post->image_prompt,
            'alt_text' => (string) $post->alt_text,
            'review_notes' => (string) $post->review_notes,
            'tilawa_id' => $post->tilawa_id,
            'lesson' => '',
        ];

        $this->links = $item->deliveries->mapWithKeys(fn ($delivery) => [$delivery->channel => (string) $delivery->external_url])->all();
        $this->times = $this->plannedTimes($item);
        $this->slotDraft = null;
        $this->resetValidation();
        $this->forget();
    }

    public function close(): void
    {
        $this->openId = null;
        $this->composing = false;
        $this->editing = false;
        $this->image = null;
        $this->draft = [];
        $this->links = [];
        $this->times = [];
        $this->slotDraft = null;
        $this->resetValidation();
    }

    public function render(): View
    {
        return view('livewire.admin.posts', [
            'desk' => app(PostDesk::class),
            'timezone' => app(PostDesk::class)->timezone(),
            'categoryList' => self::categories(),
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
            ->ofType('post')
            ->whereHasMorph('subject', [FacebookPost::class], function (Builder $q) use ($needle): void {
                $q->when($this->categoryFilter !== '', fn (Builder $q) => $q->forCategory($this->categoryFilter))
                    ->when($needle !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                        ->whereLike('title', "%{$needle}%")
                        ->orWhereLike('hook', "%{$needle}%")
                        ->orWhereLike('body', "%{$needle}%")
                        ->orWhereLike('hashtags', "%{$needle}%")));
            });
    }

    private function defaultStage(): string
    {
        $counts = $this->counts;

        foreach (['review', 'ready', 'make'] as $stage) {
            if ($counts[$stage] > 0) {
                return $stage;
            }
        }

        return 'make';
    }

    /**
     * The drafts in Write, in the order the tab shows them.
     *
     * @return list<int>
     */
    private function draftIds(): array
    {
        return $this->itemQuery()
            ->inStage('make')
            ->orderByRaw('stage_changed_at desc nulls last')
            ->orderByDesc('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * The draft shown after the given one (or before it, at the end of the
     * list), for working through the drafts in a row.
     *
     * @param  list<int>  $order
     */
    private function nextIn(array $order, int $itemId): ?int
    {
        $at = array_search($itemId, $order, true);

        if ($at === false) {
            return $order[0] ?? null;
        }

        return $order[$at + 1] ?? ($at > 0 ? $order[0] : null);
    }

    /**
     * The post before or after the one in the reader, among those waiting for
     * review. Wraps around unless told not to.
     */
    private function neighbour(int $step, bool $wrap = true): ?int
    {
        $ids = $this->reviewIds;

        if ($ids === []) {
            return null;
        }

        $at = array_search($this->readingId, $ids, true);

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

        return array_values(array_diff($ids, [$this->readingId]))[0] ?? null;
    }

    private function advanceReader(bool $done, ?int $next, string $message): void
    {
        if (! $done) {
            $this->toast(__('That is not possible at this stage.'), 'error');

            return;
        }

        $this->selected = array_values(array_diff($this->ids($this->selected), [(int) $this->readingId]));
        $this->readingId = $next;
        $this->toast($next === null ? __('All caught up. Nothing left to review.') : $message);
    }

    /**
     * The planned slot, as the form's local time, for every channel the post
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

    /**
     * @return array<string, mixed>
     */
    private function draftRules(): array
    {
        return [
            'draft.title' => ['nullable', 'string', 'max:255'],
            'draft.category' => ['nullable', 'string', 'max:100'],
            'draft.length' => ['required', Rule::in(FacebookPost::LENGTHS)],
            'draft.hook' => ['required', 'string', 'max:2000'],
            'draft.body' => ['required', 'string', 'max:20000'],
            'draft.cta' => ['nullable', 'string', 'max:2000'],
            'draft.hashtags' => ['nullable', 'string', 'max:1000'],
            'draft.image_prompt' => ['nullable', 'string', 'max:10000'],
            'draft.alt_text' => ['nullable', 'string', 'max:2000'],
            'draft.review_notes' => ['nullable', 'string', 'max:5000'],
            'draft.tilawa_id' => ['nullable', 'integer', Rule::exists('tilawat', 'id')],
            'draft.lesson' => ['nullable', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'max:15360'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function draftAttributes(): array
    {
        return [
            'draft.title' => __('Internal title'),
            'draft.hook' => __('Hook'),
            'draft.body' => __('Post body'),
            'draft.cta' => __('Call to action'),
            'draft.hashtags' => __('Hashtags'),
            'image' => __('image'),
        ];
    }

    /**
     * @return array{title: string, category: string, length: string, hook: string, body: string, cta: string, hashtags: string, image_prompt: string, alt_text: string, review_notes: string, tilawa_id: ?int, lesson: string}
     */
    private function emptyDraft(): array
    {
        return [
            'title' => '',
            'category' => '',
            'length' => 'short',
            'hook' => '',
            'body' => '',
            'cta' => '',
            'hashtags' => (string) $this->campaign?->core_hashtags,
            'image_prompt' => '',
            'alt_text' => '',
            'review_notes' => '',
            'tilawa_id' => null,
            'lesson' => '',
        ];
    }

    /**
     * One line describing what was rewritten, kept on the campaign so the
     * next written post learns from it. Null when the edit taught nothing.
     */
    private function editLesson(FacebookPost $post, string $note): ?string
    {
        $changes = collect(self::LESSON_FIELDS)
            ->filter(fn (string $label, string $field): bool => $post->isDirty($field))
            ->map(fn (string $label, string $field): string => __(':field: «:before» → «:after»', [
                'field' => __($label),
                'before' => $this->lessonSnippet($post->getOriginal($field)),
                'after' => $this->lessonSnippet($post->getAttribute($field)),
            ]))
            ->values();

        $summary = collect([trim($note), $changes->implode(' · ')])
            ->filter(fn (string $part): bool => $part !== '')
            ->implode(' — ');

        if ($summary === '') {
            return null;
        }

        return __(':date · «:title» — :summary', [
            'date' => now()->setTimezone(FacebookPost::slotTimezone())->format('Y-m-d'),
            'title' => $post->title,
            'summary' => $summary,
        ]);
    }

    private function lessonSnippet(?string $value): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');

        return $value !== '' ? Str::limit($value, 140) : __('empty');
    }

    private function hashtags(?string $hashtags): ?string
    {
        $normalised = implode(' ', preg_split('/\s+/u', trim((string) $hashtags)) ?: []);

        return $normalised !== '' ? $normalised : null;
    }

    private function nullable(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }

    protected function slotTimezone(): string
    {
        return app(PostDesk::class)->timezone();
    }

    protected function slotContentType(): string
    {
        return 'post';
    }

    protected function plannedSlotOf(ContentItem $item): ?CarbonImmutable
    {
        return $this->plannedSlots->get($item->id);
    }

    private function item(int $itemId): ContentItem
    {
        return ContentItem::query()->ofType('post')->with(['subject', 'deliveries'])->findOrFail($itemId);
    }

    private function postOf(ContentItem $item): FacebookPost
    {
        abort_unless($item->subject instanceof FacebookPost, 404);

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
        unset($this->counts, $this->needImageCount, $this->items, $this->plannedSlots, $this->missingCount, $this->openItem, $this->reviewIds, $this->readerItem, $this->draftTilawa);
    }

    private function toast(string $message, string $tone = 'success'): void
    {
        $this->forget();
        $this->dispatch('admin-toast', message: $message, tone: $tone);
    }
}
