<?php

namespace App\Livewire\Admin;

use App\Models\Channel;
use App\Models\ContentItem;
use App\Models\Tilawa;
use App\Services\AutoShortQueue;
use App\Services\ContentActions;
use App\Services\ShortDrafts;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A recitation and everything branching from it: the raw recitation on the
 * site at the root, then its long video, shorts and posts with the stage and
 * channels of each. New branches start from here.
 */
class RecitationTree extends Component
{
    #[Locked]
    public int $tilawaId;

    public function mount(Tilawa $tilawa): void
    {
        $this->tilawaId = $tilawa->id;
    }

    #[Computed]
    public function tilawa(): Tilawa
    {
        return Tilawa::query()->with(['qari', 'source'])->findOrFail($this->tilawaId);
    }

    /**
     * @return array<string, Collection<int, ContentItem>>
     */
    #[Computed]
    public function branches(): array
    {
        $items = ContentItem::query()
            ->where('tilawa_id', $this->tilawaId)
            ->with(['subject', 'deliveries'])
            ->latest('id')
            ->get();

        return collect(ContentItem::TYPES)
            ->mapWithKeys(fn (string $type) => [$type => $items->where('type', $type)->values()])
            ->all();
    }

    /**
     * @return Collection<int, Channel>
     */
    #[Computed]
    public function channels(): Collection
    {
        return Channel::query()->active()->ordered()->get();
    }

    #[Computed]
    public function canAutoShort(): bool
    {
        return app(AutoShortQueue::class)->canQueueFor($this->tilawa);
    }

    public function startLongVideo(ContentActions $actions): void
    {
        $item = $actions->startLongVideo($this->tilawa);

        $this->redirect($item->editorUrl());
    }

    public function autoShort(AutoShortQueue $queue): void
    {
        if (! $this->canAutoShort) {
            $this->dispatch('admin-toast', message: __('Only a live recitation of at least 90 seconds can give a short.'), tone: 'error');

            return;
        }

        $queue->queueForTilawa($this->tilawa, Auth::user());

        unset($this->branches);
        $this->dispatch('admin-toast', message: __('Short queued. It appears in Make while it renders.'), tone: 'success');
    }

    /**
     * Open the short editor on a new draft cut from this recitation.
     */
    public function editShort(ShortDrafts $drafts): void
    {
        $tilawa = $this->tilawa;

        if ($tilawa->status !== 'active' || (int) $tilawa->duration < ShortEditor::MIN_LENGTH) {
            $this->dispatch('admin-toast', message: __('That is not possible at this stage.'), tone: 'error');

            return;
        }

        $this->redirectRoute('admin.make.shorts.edit', ['clip' => $drafts->start($tilawa, Auth::user())]);
    }

    public function render(): View
    {
        return view('livewire.admin.recitation-tree');
    }
}
