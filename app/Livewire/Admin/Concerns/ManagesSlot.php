<?php

namespace App\Livewire\Admin\Concerns;

use App\Models\Channel;
use App\Models\ContentItem;
use App\Models\Delivery;
use App\Models\FacebookPost;
use App\Services\ContentActions;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;

/**
 * What the boards share about an approved piece's slot: choosing its time by
 * hand, going back to the automatic slot, and posting it on a channel at once.
 */
trait ManagesSlot
{
    /** The time in the slot editor, as local Y-m-d\TH:i; null while it is closed. */
    public ?string $slotDraft = null;

    public ?int $confirmingPostNowId = null;

    public ?string $confirmingPostNowChannel = null;

    abstract protected function slotTimezone(): string;

    abstract protected function plannedSlotOf(ContentItem $item): ?CarbonImmutable;

    abstract protected function slotContentType(): string;

    public function editSlot(): void
    {
        $slot = $this->plannedSlotOf($this->item((int) $this->openId));
        $now = CarbonImmutable::now($this->slotTimezone());

        $this->resetValidation('slotDraft');
        $this->slotDraft = ($slot === null || $slot->lt($now) ? $now->addHour()->startOfHour() : $slot)->format('Y-m-d\TH:i');
    }

    public function cancelSlot(): void
    {
        $this->slotDraft = null;
        $this->resetValidation('slotDraft');
    }

    public function saveSlot(ContentActions $actions): void
    {
        $this->validate(
            ['slotDraft' => ['required', 'date_format:Y-m-d\TH:i']],
            ['slotDraft.*' => __('Choose a day and a time.')],
        );

        $at = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $this->slotDraft, $this->slotTimezone())->startOfMinute();

        if ($at->isPast()) {
            $this->addError('slotDraft', __('Choose a time that has not passed.'));

            return;
        }

        if ($at->gt(now()->addYear())) {
            $this->addError('slotDraft', __('Choose a time within a year from now.'));

            return;
        }

        $this->applySlot($at, $actions, __('Time saved.'));
    }

    /**
     * Forget the chosen time and let the plan book the piece again.
     */
    public function resetSlot(ContentActions $actions): void
    {
        $this->applySlot(null, $actions, __('Back in the automatic plan.'));
    }

    public function confirmPostNow(int $itemId, string $channel): void
    {
        $this->confirmingPostNowId = $itemId;
        $this->confirmingPostNowChannel = $channel;
    }

    public function cancelPostNow(): void
    {
        $this->confirmingPostNowId = null;
        $this->confirmingPostNowChannel = null;
    }

    public function postNow(ContentActions $actions): void
    {
        if ($this->confirmingPostNowId === null) {
            return;
        }

        $item = $this->item($this->confirmingPostNowId);
        $channel = $this->channels->firstWhere('key', $this->confirmingPostNowChannel);
        $this->cancelPostNow();

        if ($channel === null || ! $channel->isConnected()) {
            $this->toast(__('Connect the channel on the Channels page first.'), 'error');

            return;
        }

        $done = $actions->postNow($item, $channel->key, Auth::id());

        $this->toast($done ? __('On its way to :channel. It is live in a few minutes.', ['channel' => $channel->label()]) : __('That is not possible at this stage.'), $done ? 'success' : 'error');

        if ($done) {
            $this->open($item->id);
        }
    }

    /**
     * Whether the piece can still be posted on the channel from here. Text
     * posts only go to Facebook. Uses the loaded deliveries.
     */
    public function canPostNow(ContentItem $item, Channel $channel): bool
    {
        $delivery = $item->deliveryTo($channel->key);

        return $item->approved_at !== null
            && ($channel->key === 'facebook' || ! $item->subject instanceof FacebookPost)
            && $channel->isConnected()
            && ($delivery === null || $delivery->isStopped());
    }

    /**
     * @return Collection<int, Channel>
     */
    public function postNowChannels(ContentItem $item): Collection
    {
        return $this->channels->filter(fn (Channel $channel) => $this->canPostNow($item, $channel))->values();
    }

    /**
     * Whether something is on its way to a channel, so the page keeps itself
     * up to date.
     */
    #[Computed]
    public function isSending(): bool
    {
        return Delivery::query()
            ->whereIn('status', ['pending', 'processing'])
            ->whereRelation('contentItem', 'type', $this->slotContentType())
            ->get()
            ->contains(fn (Delivery $delivery) => $delivery->isBeingSent());
    }

    private function applySlot(?CarbonImmutable $at, ContentActions $actions, string $message): void
    {
        $item = $this->item((int) $this->openId);
        $done = $actions->chooseSlot($item, $at);

        $this->toast($done ? $message : __('That is not possible at this stage.'), $done ? 'success' : 'error');
        $this->open($item->id, keepStage: true);
    }
}
