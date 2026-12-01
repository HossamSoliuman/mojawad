<?php

namespace App\Services;

use App\Jobs\AlignSubtitles;
use App\Jobs\MasterTilawaAudio;
use App\Jobs\PublishToFacebook;
use App\Jobs\PublishToYoutube;
use App\Jobs\RenderBrandCover;
use App\Jobs\RenderBrandedVideo;
use App\Models\Delivery;
use App\Models\Tilawa;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;

class PublishingPipeline
{
    public const PLATFORMS = ['youtube', 'facebook', 'podcast'];

    /** The render steps in the order the chain runs them. */
    public const STEPS = ['subtitles', 'cover', 'audio', 'video'];

    /**
     * Record the step a recitation's render has reached, so the long videos
     * page can show its progress. Kept in the cache: it only matters while
     * the render runs.
     */
    public static function markStep(int $tilawaId, string $step): void
    {
        Cache::put(self::stepKey($tilawaId), $step, now()->addDay());
    }

    /**
     * The step a running render has reached, or null while it still waits in
     * the queue.
     */
    public static function stepOf(int $tilawaId): ?string
    {
        return Cache::get(self::stepKey($tilawaId));
    }

    public static function stepLabel(string $step): string
    {
        return match ($step) {
            'subtitles' => __('Aligning the subtitles'),
            'cover' => __('Drawing the cover'),
            'audio' => __('Mastering the audio'),
            'video' => __('Rendering the video'),
            default => $step,
        };
    }

    /**
     * Dispatch the brand chain. Subtitles + cover only need the ayah range, the
     * master embeds the cover, and the video needs the master + subtitles — so
     * the chain order encodes those dependencies.
     */
    public function prepare(Tilawa $tilawa): void
    {
        Cache::forget(self::stepKey($tilawa->id));

        $tilawa->update(['brand_status' => 'processing', 'brand_error' => null]);

        Bus::chain([
            new AlignSubtitles($tilawa->id),
            new RenderBrandCover($tilawa->id),
            new MasterTilawaAudio($tilawa->id),
            new RenderBrandedVideo($tilawa->id),
        ])->dispatch();
    }

    /**
     * Stop a running render. Queued steps see the status change and skip, and a
     * step already running throws its output away when it finishes. A video
     * rendered before goes back to review; otherwise the card is editable again.
     */
    public function cancel(Tilawa $tilawa): bool
    {
        if ($tilawa->brand_status !== 'processing') {
            return false;
        }

        Cache::forget(self::stepKey($tilawa->id));

        $tilawa->update([
            'brand_status' => $tilawa->brand_video_path ? 'ready' : 'none',
            'brand_error' => null,
        ]);

        return true;
    }

    public static function isCancelled(int $tilawaId): bool
    {
        return Tilawa::query()->whereKey($tilawaId)->value('brand_status') !== 'processing';
    }

    /**
     * Create/refresh a delivery per selected platform and dispatch the
     * matching publisher. Podcast has no upload API — "publishing" just completes
     * the row so the RSS feed picks it up on its next poll. The per-platform meta
     * (title, description) is stored on the row so the publishers ship exactly
     * what the admin composed in the Publishing tab.
     *
     * @param  list<string>  $platforms
     * @param  array<string, array{hook?: string, title?: string, description?: string}>  $meta
     */
    public function publish(Tilawa $tilawa, array $platforms, ?int $userId, array $meta = []): void
    {
        foreach (array_intersect($platforms, self::PLATFORMS) as $platform) {
            $publication = Delivery::updateOrCreate(
                ['content_item_id' => app(ContentSpine::class)->longVideoFor($tilawa)->id, 'channel' => $platform],
                [
                    'status' => 'pending',
                    'error' => null,
                    'created_by' => $userId,
                    'meta' => $meta[$platform] ?? null,
                ],
            );

            match ($platform) {
                'youtube' => PublishToYoutube::dispatch($publication->id),
                'facebook' => PublishToFacebook::dispatch($publication->id),
                'podcast' => $this->completePodcast($tilawa, $publication),
            };
        }
    }

    private static function stepKey(int $tilawaId): string
    {
        return "long-video:render-step:{$tilawaId}";
    }

    private function completePodcast(Tilawa $tilawa, Delivery $publication): void
    {
        $publication->update([
            'status' => 'completed',
            'external_url' => route('podcast.feed'),
            'published_at' => now(),
            'error' => null,
        ]);

        // The recitation is now public: surface it on the site and in the feed,
        // and move it into the final Published stage of the production pipeline.
        $tilawa->update([
            'status' => 'active',
            'review_status' => 'approved',
            'production_stage' => 'published',
        ]);

        Cache::forget('homepage_data');
    }
}
