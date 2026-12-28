<?php

namespace App\Livewire\Admin\Concerns;

use App\Models\ContentItem;
use App\Services\ContentActions;
use App\Services\FacebookPostPublisher;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;
use Throwable;

/**
 * Taking a piece the app posted off the Facebook page, from its card or its
 * panel, after a confirmation.
 */
trait DeletesFromFacebook
{
    public ?int $confirmingFacebookDeleteId = null;

    public function confirmFacebookDelete(int $itemId): void
    {
        $this->confirmingFacebookDeleteId = $itemId;
    }

    public function cancelFacebookDelete(): void
    {
        $this->confirmingFacebookDeleteId = null;
    }

    public function deleteFromFacebook(ContentActions $actions): void
    {
        if ($this->confirmingFacebookDeleteId === null) {
            return;
        }

        $item = $this->item($this->confirmingFacebookDeleteId);
        $this->confirmingFacebookDeleteId = null;

        if (! FacebookPostPublisher::enabled()) {
            $this->toast(__('Add the Facebook page id and access token first.'), 'error');

            return;
        }

        try {
            $done = $actions->deleteFromFacebook($item);
        } catch (ConnectionException) {
            $this->toast(__('Facebook did not answer. Try again.'), 'error');

            return;
        } catch (Throwable $exception) {
            report($exception);
            $this->toast(Str::limit($exception->getMessage(), 300), 'error');

            return;
        }

        $this->toast(match (true) {
            ! $done => __('That is not possible at this stage.'),
            $item->refresh()->stage === 'review' => __('Deleted from Facebook. It is back in Review.'),
            default => __('Deleted from Facebook.'),
        }, $done ? 'success' : 'error');

        if ($done && $this->openId === $item->id) {
            $this->open($item->id);
        }
    }

    /**
     * Whether the piece is on the page through the app. Uses the loaded deliveries.
     */
    public function canDeleteFromFacebook(ContentItem $item): bool
    {
        return $item->deliveryTo('facebook')?->isDeletable() ?? false;
    }
}
