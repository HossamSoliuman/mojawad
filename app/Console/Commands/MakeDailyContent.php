<?php

namespace App\Console\Commands;

use App\Services\DailyContent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class MakeDailyContent extends Command
{
    protected $signature = 'content:make-daily
                            {--long-videos= : Long videos to make (defaults to config publishing.daily.long_videos)}
                            {--shorts= : Shorts to make (defaults to config publishing.daily.shorts)}';

    protected $description = 'Pick recitations and queue the day\'s long videos and shorts for review';

    public function handle(DailyContent $daily): int
    {
        if (! $daily->hasDiskSpace()) {
            Log::error('[content:make-daily] skipped, the disk is almost full.');
            $this->error('Skipped, the disk is almost full.');

            return self::FAILURE;
        }

        $shorts = $daily->makeShorts((int) ($this->option('shorts') ?? config('publishing.daily.shorts')));
        $longVideos = $daily->makeLongVideos((int) ($this->option('long-videos') ?? config('publishing.daily.long_videos')));

        $this->info(count($shorts).' shorts queued.');
        array_walk($shorts, fn (string $title) => $this->line('  '.$title));
        $this->info(count($longVideos).' long videos queued.');
        array_walk($longVideos, fn (string $title) => $this->line('  '.$title));

        return self::SUCCESS;
    }
}
