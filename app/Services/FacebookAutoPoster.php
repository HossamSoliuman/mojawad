<?php

namespace App\Services;

use App\Jobs\PublishFacebookPost;
use App\Jobs\PublishToFacebook;
use App\Models\ContentItem;
use App\Models\Delivery;
use App\Models\FacebookPost;
use App\Support\FacebookSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Auto posting to the Facebook page. Text posts keep their own record of the
 * page, so they are claimed there and not through a delivery.
 */
class FacebookAutoPoster extends AutoPoster
{
    public function __construct(
        PostDesk $posts,
        ShortDesk $shorts,
        LongVideoDesk $longVideos,
        ContentActions $actions,
        private FacebookPostPublisher $page,
    ) {
        parent::__construct($posts, $shorts, $longVideos, $actions);
    }

    public function channel(): string
    {
        return 'facebook';
    }

    public function isConnected(): bool
    {
        return FacebookPublisher::enabled();
    }

    protected function types(): array
    {
        return ['short', 'post'];
    }

    protected function credentialProblem(): ?string
    {
        return $this->page->credentialProblem();
    }

    protected function canHold(CarbonImmutable $at): bool
    {
        return FacebookSchedule::canHold($at);
    }

    protected function jobFor(Delivery $delivery, ?CarbonImmutable $at): ShouldQueue
    {
        return new PublishToFacebook($delivery->id, $at?->getTimestamp());
    }

    protected function claim(ContentItem $item, CarbonImmutable $at): ?ShouldQueue
    {
        if (! $item->subject instanceof FacebookPost) {
            return parent::claim($item, $at);
        }

        $claimed = FacebookPost::query()
            ->whereKey($item->subject->id)
            ->where('status', 'scheduled')
            ->whereNull('external_id')
            ->whereNull('publish_attempted_at')
            ->update(['publish_attempted_at' => now()]) === 1;

        return $claimed ? new PublishFacebookPost($item->subject->id, $at->getTimestamp()) : null;
    }

    public function failCutOffUploads(): void
    {
        parent::failCutOffUploads();

        FacebookPost::query()
            ->where('status', 'scheduled')
            ->whereNull('external_id')
            ->whereNull('publish_error')
            ->where('publish_attempted_at', '<', $this->cutOffBefore())
            ->get()
            ->each(fn (FacebookPost $post) => $post->update(['publish_error' => $this->cutOffMessage()]));
    }
}
