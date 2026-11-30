<?php

namespace App\Observers;

use App\Models\Delivery;
use App\Services\ContentSpine;

/**
 * A delivery being booked, posted or undone can move its item to another stage.
 */
class DeliveryObserver
{
    public function __construct(private ContentSpine $spine) {}

    public function saved(Delivery $delivery): void
    {
        $this->refreshItem($delivery);
    }

    public function deleted(Delivery $delivery): void
    {
        $this->refreshItem($delivery);
    }

    private function refreshItem(Delivery $delivery): void
    {
        $item = $delivery->contentItem()->first();

        if ($item !== null) {
            $this->spine->refresh($item);
        }
    }
}
