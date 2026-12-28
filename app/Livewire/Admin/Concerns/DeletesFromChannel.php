<?php

namespace App\Livewire\Admin\Concerns;

use App\Models\Channel;
use App\Models\ContentItem;
use App\Services\ContentActions;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;
use Throwable;

/**
 * Taking a piece the app posted off a channel, from its card or its panel,
 * after a confirmation.
 */
trait DeletesFromChannel
{
    public ?int $confirmingDeleteId = null;

    /** The one channel to delete from; null offers every channel it is on. */
    public ?string $confirmingDeleteChannel = null;

    public function confirmChannelDelete(int $itemId, ?string $channel = null): void
    {
        $this->confirmingDeleteId = $itemId;
        $this->confirmingDeleteChannel = $channel;
    }

    public function cancelChannelDelete(): void
    {
        $this->confirmingDeleteId = null;
        $this->confirmingDeleteChannel = null;
    }

    public function deleteFromChannel(string $key, ContentActions $actions): void
    {
        if ($this->confirmingDeleteId === null) {
            return;
        }

        $item = $this->item($this->confirmingDeleteId);
        $channel = $this->channels->firstWhere('key', $key);
        $this->cancelChannelDelete();

        if ($channel === null || ! $channel->isConnected()) {
            $this->toast(__('Connect the channel on the Channels page first.'), 'error');

            return;
        }

        try {
            $done = $actions->deleteFromChannel($item, $key);
        } catch (ConnectionException) {
            $this->toast(__(':channel did not answer. Try again.', ['channel' => $channel->label()]), 'error');

            return;
        } catch (Throwable $exception) {
            report($exception);
            $this->toast(Str::limit($exception->getMessage(), 300), 'error');

            return;
        }

        $this->toast(match (true) {
            ! $done => __('That is not possible at this stage.'),
            $item->refresh()->stage === 'review' => __('Deleted from :channel. It is back in Review.', ['channel' => $channel->label()]),
            default => __('Deleted from :channel.', ['channel' => $channel->label()]),
        }, $done ? 'success' : 'error');

        if ($done && $this->openId === $item->id) {
            $this->open($item->id);
        }
    }

    /**
     * The channels the piece is on through the app, so it can be deleted there
     * from here. Uses the loaded deliveries.
     *
     * @return Collection<int, Channel>
     */
    public function deletableChannels(ContentItem $item, ?string $only = null): Collection
    {
        return $this->channels
            ->filter(fn (Channel $channel) => ($only === null || $channel->key === $only) && $item->deliveryTo($channel->key)?->isDeletable())
            ->values();
    }

    /**
     * The channels the open confirmation offers to delete from.
     *
     * @return Collection<int, Channel>
     */
    public function confirmingDeleteChannels(): Collection
    {
        return $this->confirmingDeleteId === null
            ? new Collection
            : $this->deletableChannels($this->item($this->confirmingDeleteId), $this->confirmingDeleteChannel);
    }
}
