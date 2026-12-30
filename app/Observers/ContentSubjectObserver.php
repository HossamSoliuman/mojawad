<?php

namespace App\Observers;

use App\Models\FacebookPost;
use App\Models\Tilawa;
use App\Models\VideoClip;
use App\Services\ContentSpine;
use Illuminate\Database\Eloquent\Model;

/**
 * Keeps the content item of a recitation, clip or Facebook post in step with
 * the asset whenever a field that decides its stage or its title changes.
 */
class ContentSubjectObserver
{
    public function __construct(private ContentSpine $spine) {}

    public function saved(Model $subject): void
    {
        if ($subject->wasRecentlyCreated || $subject->wasChanged($this->watchedFields($subject))) {
            $this->spine->sync($subject);
        }
    }

    public function deleted(Model $subject): void
    {
        $this->spine->forget($subject);
    }

    /**
     * @return list<string>
     */
    private function watchedFields(Model $subject): array
    {
        return match (true) {
            $subject instanceof Tilawa => ['production_stage', 'brand_status', 'qari_id', 'title_ar'],
            $subject instanceof VideoClip => ['status', 'tilawa_id', 'subtitles'],
            $subject instanceof FacebookPost => ['status', 'title', 'scheduled_for', 'published_at', 'external_id', 'external_url', 'publish_error'],
            default => [],
        };
    }
}
