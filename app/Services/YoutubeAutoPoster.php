<?php

namespace App\Services;

use App\Jobs\PublishToYoutube;
use App\Models\Delivery;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Auto posting to the YouTube channel.
 */
class YoutubeAutoPoster extends AutoPoster
{
    public function __construct(
        PostDesk $posts,
        ShortDesk $shorts,
        LongVideoDesk $longVideos,
        ContentActions $actions,
        private YoutubeConnection $connection,
    ) {
        parent::__construct($posts, $shorts, $longVideos, $actions);
    }

    public function channel(): string
    {
        return 'youtube';
    }

    public function isConnected(): bool
    {
        return $this->connection->isConnected();
    }

    protected function types(): array
    {
        return ['long_video', 'short'];
    }

    protected function credentialProblem(): ?string
    {
        return $this->connection->problem();
    }

    protected function canHold(CarbonImmutable $at): bool
    {
        return YoutubePublisher::canHold($at);
    }

    protected function jobFor(Delivery $delivery, ?CarbonImmutable $at): ShouldQueue
    {
        return new PublishToYoutube($delivery->id, $at?->getTimestamp());
    }
}
