<?php

namespace App\Services;

use App\Models\ContentItem;
use App\Models\Tilawa;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Starts the day's long videos and shorts. Everything it makes stops at
 * review; nothing is posted from here.
 */
class DailyContent
{
    public function __construct(
        private RecitationSuggester $suggester,
        private ContentActions $actions,
        private PublishingPipeline $pipeline,
        private AutoShortQueue $shorts,
    ) {}

    /**
     * Queue up to the given number of long videos, keeping the review list
     * within its limit.
     *
     * @return list<string> titles of the recitations picked
     */
    public function makeLongVideos(int $count): array
    {
        $pool = $this->suggester->longVideoPool()->where('status', 'active')->whereNotNull('audio_path');
        $ids = $this->suggester->longVideos($pool, $this->roomFor('long_video', $count));

        return array_map(function (int $id): string {
            $tilawa = Tilawa::query()->findOrFail($id);

            $this->actions->startLongVideo($tilawa);
            $this->pipeline->prepare($tilawa->refresh());

            return $tilawa->title_ar;
        }, $ids);
    }

    /**
     * Queue up to the given number of shorts, keeping the review list within
     * its limit.
     *
     * @return list<string> titles of the recitations picked
     */
    public function makeShorts(int $count): array
    {
        $owner = User::role('admin')->orderBy('id')->first() ?? throw new RuntimeException('No admin user to own the shorts.');
        $pool = $this->suggester->shortPool()->whereNotNull('audio_path');
        $ids = $this->suggester->shorts($pool, $this->roomFor('short', $count));

        return array_map(function (int $id) use ($owner): string {
            $tilawa = Tilawa::query()->findOrFail($id);

            $this->shorts->queueForTilawa($tilawa, $owner);

            return $tilawa->title_ar;
        }, $ids);
    }

    /**
     * Whether the disk has room for another day of renders.
     */
    public function hasDiskSpace(): bool
    {
        $free = disk_free_space(Storage::disk(config('publishing.disk'))->path(''));

        return $free === false || $free >= config('publishing.daily.min_free_gb') * 1024 ** 3;
    }

    private function roomFor(string $type, int $count): int
    {
        $waiting = ContentItem::query()->ofType($type)->inStage('review')->count();

        return max(0, min($count, config("publishing.daily.max_in_review.{$type}") - $waiting));
    }
}
