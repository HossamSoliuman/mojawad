<?php

namespace App\Livewire\Admin;

use App\Models\Channel;
use App\Models\ContentItem;
use App\Models\Delivery;
use App\Models\Qari;
use App\Services\ContentActions;
use App\Services\ContentSpine;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * One stage board for every content type: tabs for each stage, a card per
 * piece, and a side panel to review it, approve it and record where it went
 * out. Without a type it spans all types (the Review inbox).
 */
class ContentBoard extends Component
{
    #[Locked]
    public ?string $type = null;

    #[Url(except: '')]
    public string $stage = '';

    #[Url(except: '')]
    public string $kind = '';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: null)]
    public ?int $qari = null;

    #[Url(as: 'item', except: null)]
    public ?int $openId = null;

    public int $limit = 24;

    /** @var array<string, string> */
    public array $links = [];

    /** @var array<string, string> */
    public array $times = [];

    public ?int $confirmingDiscardId = null;

    public function mount(?string $type = null, ?string $startStage = null): void
    {
        abort_unless($type === null || in_array($type, ContentItem::TYPES, true), 404);

        $this->type = $type;

        app(ContentSpine::class)->settleDue();

        if ($startStage !== null && $this->stage === '') {
            $this->stage = $startStage;
        }

        if (! in_array($this->stage, $this->stages(), true)) {
            $this->stage = $this->defaultStage();
        }

        if ($this->openId !== null) {
            $this->open($this->openId);
        }
    }

    /**
     * @return list<string>
     */
    public function stages(): array
    {
        return ContentItem::stagesFor($this->type ?? ($this->kind ?: null));
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function stageCounts(): array
    {
        $counts = $this->baseQuery()
            ->selectRaw('stage, count(*) as total')
            ->groupBy('stage')
            ->pluck('total', 'stage');

        return collect($this->stages())->mapWithKeys(fn (string $stage) => [$stage => (int) ($counts[$stage] ?? 0)])->all();
    }

    /**
     * @return Collection<int, ContentItem>
     */
    #[Computed]
    public function items(): Collection
    {
        $query = $this->baseQuery()
            ->inStage($this->stage)
            ->with(['subject', 'qari', 'deliveries']);

        match ($this->stage) {
            'ready' => $query->orderBy('approved_at')->orderBy('id'),
            'make', 'review', 'failed' => $query->orderByRaw('stage_changed_at desc nulls last')->orderByDesc('id'),
            default => $query->orderByDesc('updated_at')->orderByDesc('id'),
        };

        return $query->limit($this->limit + 1)->get();
    }

    #[Computed]
    public function openItem(): ?ContentItem
    {
        return $this->openId === null
            ? null
            : ContentItem::query()->with(['subject', 'qari', 'tilawa', 'deliveries'])->find($this->openId);
    }

    /**
     * What the side panel shows for the open piece: the moves it allows and,
     * per channel it targets, its delivery and whether a post can be recorded.
     *
     * @return array{canApprove: bool, canSendBack: bool, channels: \Illuminate\Support\Collection<int, array{channel: Channel, delivery: ?Delivery, state: string, recordable: bool}>}|null
     */
    #[Computed]
    public function panel(): ?array
    {
        $item = $this->openItem;

        if ($item === null) {
            return null;
        }

        $actions = app(ContentActions::class);

        return [
            'canApprove' => $actions->canApprove($item),
            'canSendBack' => $actions->canSendBack($item),
            'channels' => $this->channels->filter(fn (Channel $channel) => $channel->accepts($item->type))->values()->map(fn (Channel $channel) => [
                'channel' => $channel,
                'delivery' => $item->deliveryTo($channel->key),
                'state' => $item->channelState($channel->key),
                'recordable' => $actions->canRecordPost($item, $channel->key),
            ]),
        ];
    }

    /**
     * @return Collection<int, Channel>
     */
    #[Computed]
    public function channels(): Collection
    {
        return Channel::query()->active()->ordered()->get();
    }

    /**
     * Qaris that have at least one piece on this board, for the filter.
     *
     * @return Collection<int, Qari>
     */
    #[Computed]
    public function qaris(): Collection
    {
        $ids = ContentItem::query()
            ->when($this->type, fn (Builder $q) => $q->ofType($this->type))
            ->whereNotNull('qari_id')
            ->distinct()
            ->pluck('qari_id');

        return Qari::query()->whereIn('id', $ids)->ordered()->get();
    }

    public function selectStage(string $stage): void
    {
        abort_unless(in_array($stage, $this->stages(), true), 404);

        $this->stage = $stage;
        $this->limit = 24;
    }

    public function selectKind(string $kind): void
    {
        abort_unless($kind === '' || in_array($kind, ContentItem::TYPES, true), 404);

        $this->kind = $kind;
        $this->limit = 24;
        unset($this->stageCounts, $this->items);

        if (! in_array($this->stage, $this->stages(), true)) {
            $this->stage = $this->defaultStage();
        }
    }

    public function updatedSearch(): void
    {
        $this->limit = 24;
    }

    public function updatedQari(): void
    {
        $this->limit = 24;
    }

    public function loadMore(): void
    {
        $this->limit += 24;
    }

    public function open(int $itemId): void
    {
        $item = ContentItem::query()->with('deliveries')->find($itemId);

        if ($item === null) {
            $this->openId = null;

            return;
        }

        $this->openId = $item->id;
        $this->links = $item->deliveries->mapWithKeys(fn ($d) => [$d->channel => (string) $d->external_url])->all();
        $this->times = [];
        unset($this->openItem, $this->panel);
    }

    public function close(): void
    {
        $this->openId = null;
        $this->links = [];
        $this->times = [];
    }

    public function approve(int $itemId, ContentActions $actions): void
    {
        $this->report($actions->approve($this->item($itemId)), __('Approved.'));
    }

    public function sendBack(int $itemId, ContentActions $actions): void
    {
        $this->report($actions->sendBack($this->item($itemId)), __('Sent back.'));
    }

    public function markPosted(string $channel, ContentActions $actions): void
    {
        $item = $this->item((int) $this->openId);

        $this->validate([
            "links.$channel" => ['nullable', 'url', 'max:2048'],
            "times.$channel" => ['nullable', 'date'],
        ], [], [
            "links.$channel" => __('link'),
            "times.$channel" => __('time'),
        ]);

        $this->report(
            $actions->markPosted($item, $channel, $this->links[$channel] ?? null, $this->localTime($this->times[$channel] ?? null), Auth::id()),
            __('Marked as posted.'),
        );
    }

    public function book(string $channel, ContentActions $actions): void
    {
        $item = $this->item((int) $this->openId);

        $this->validate(["times.$channel" => ['required', 'date']], [], ["times.$channel" => __('time')]);

        $this->report($actions->book($item, $channel, $this->localTime($this->times[$channel]), Auth::id()), __('Booked.'));
    }

    public function saveLink(string $channel, ContentActions $actions): void
    {
        $item = $this->item((int) $this->openId);

        $this->validate(["links.$channel" => ['required', 'url', 'max:2048']], [], ["links.$channel" => __('link')]);

        $this->report($actions->saveLink($item, $channel, $this->links[$channel]), __('Link saved.'));
    }

    public function unmarkPosted(string $channel, ContentActions $actions): void
    {
        $this->report($actions->unmarkPosted($this->item((int) $this->openId), $channel), __('Undone.'));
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

        $done = $actions->discard($this->item($this->confirmingDiscardId));

        if ($done && $this->openId === $this->confirmingDiscardId) {
            $this->close();
        }

        $this->confirmingDiscardId = null;
        $this->report($done, __('Short discarded.'));
    }

    /**
     * Times typed in the panel are local to the posting schedule's timezone.
     */
    public static function scheduleTimezone(): string
    {
        return (string) config('publishing.schedule.timezone', config('app.timezone'));
    }

    public function render(): View
    {
        return view('livewire.admin.content-board', [
            'stages' => $this->stages(),
        ]);
    }

    private function baseQuery(): Builder
    {
        $needle = trim($this->search);

        return ContentItem::query()
            ->when($this->type ?? ($this->kind ?: null), fn (Builder $q, string $type) => $q->ofType($type))
            ->when($this->qari, fn (Builder $q, int $qari) => $q->where('qari_id', $qari))
            ->when($needle !== '', fn (Builder $q) => $q->where(function (Builder $q) use ($needle): void {
                $q->whereLike('title', "%{$needle}%")
                    ->orWhereHas('tilawa', fn (Builder $q) => $q->whereLike('title_ar', "%{$needle}%"))
                    ->orWhereHas('qari', fn (Builder $q) => $q->whereLike('name_ar', "%{$needle}%")->orWhereLike('name_en', "%{$needle}%"));
            }));
    }

    private function defaultStage(): string
    {
        $counts = $this->stageCounts();

        if (($counts['review'] ?? 0) > 0) {
            return 'review';
        }

        return collect($counts)->filter()->keys()->first() ?? 'make';
    }

    private function item(int $itemId): ContentItem
    {
        return ContentItem::query()->with(['subject', 'deliveries'])->findOrFail($itemId);
    }

    private function localTime(?string $value): ?CarbonImmutable
    {
        return filled($value) ? CarbonImmutable::parse($value, self::scheduleTimezone()) : null;
    }

    private function report(bool $done, string $message): void
    {
        unset($this->items, $this->stageCounts, $this->openItem, $this->panel);

        $this->dispatch('admin-toast', message: $done ? $message : __('That is not possible at this stage.'), tone: $done ? 'success' : 'error');
    }
}
