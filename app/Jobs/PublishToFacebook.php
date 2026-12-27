<?php

namespace App\Jobs;

use App\Models\Delivery;
use App\Models\Tilawa;
use App\Services\FacebookPublisher;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

class PublishToFacebook implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /**
     * @param  int|null  $goesLiveAt  when Facebook should show the video, or null for at once
     */
    public function __construct(public int $publicationId, public ?int $goesLiveAt = null) {}

    public function handle(FacebookPublisher $publisher): void
    {
        $publication = Delivery::with('contentItem.subject')->find($this->publicationId);

        if ($publication === null || $publication->status === 'completed') {
            return;
        }

        if (! FacebookPublisher::enabled()) {
            $publication->update(['status' => 'failed', 'error' => __('Facebook is not configured.'), 'scheduled_at' => null]);

            return;
        }

        $publication->update(['status' => 'processing', 'error' => null]);

        $result = $publisher->publish($publication, $this->goesLiveAt === null ? null : CarbonImmutable::createFromTimestampUTC($this->goesLiveAt));

        $publication->update([
            'status' => 'completed',
            'external_id' => $result['id'],
            'external_url' => $result['url'],
            'published_at' => $result['goes_live_at'] ?? now(),
            'error' => null,
        ]);

        $this->advanceToPublished($publication);
    }

    /**
     * A successful upload is the recitation's first live platform, so move it
     * out of the Publishing stage into Published, where it frees its slot for
     * the next video. The platforms it still misses are flagged on the item.
     */
    private function advanceToPublished(Delivery $publication): void
    {
        $tilawa = $publication->contentItem?->subject;

        if ($tilawa instanceof Tilawa && $tilawa->production_stage === 'publishing') {
            $tilawa->update(['production_stage' => 'published']);
        }
    }

    public function failed(Throwable $exception): void
    {
        Delivery::find($this->publicationId)?->update([
            'status' => 'failed',
            'error' => Str::limit($exception->getMessage(), 1000),
            'scheduled_at' => null,
        ]);
    }
}
