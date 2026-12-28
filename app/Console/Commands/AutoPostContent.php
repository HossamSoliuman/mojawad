<?php

namespace App\Console\Commands;

use App\Services\AutoPoster;
use App\Services\FacebookAutoPoster;
use App\Services\YoutubeAutoPoster;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class AutoPostContent extends Command
{
    protected $signature = 'content:auto-post';

    protected $description = 'Send approved content whose slot is near to the channels with auto posting on';

    /**
     * Every channel looks for its pieces before any of them takes one: a taken
     * piece leaves the plan, and the channels after it would miss the slot.
     */
    public function handle(FacebookAutoPoster $facebook, YoutubeAutoPoster $youtube): int
    {
        $posters = collect([$facebook, $youtube]);

        $posters->each(fn (AutoPoster $poster) => $poster->failCutOffUploads());
        $due = $posters->map(fn (AutoPoster $poster) => $poster->due());
        $taken = $posters->map(fn (AutoPoster $poster, int $index) => $poster->take($due[$index]));

        $results = $posters->map(fn (AutoPoster $poster, int $index) => $this->send($poster, $taken[$index]));

        return $results->contains(false) ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  array{jobs: Collection<int, ShouldQueue>, problem: ?string}  $taken
     */
    private function send(AutoPoster $poster, array $taken): bool
    {
        $channel = $poster->channel();

        if ($taken['problem'] !== null) {
            Log::warning("[content:auto-post] {$channel} on hold, the connection failed.", ['error' => $taken['problem']]);
            $this->error("{$channel}: on hold, the connection failed: {$taken['problem']}");

            return false;
        }

        [$sent, $failed] = $taken['jobs']->partition(fn (ShouldQueue $job) => $poster->send($job));
        $this->info("{$channel}: {$sent->count()} sent, {$failed->count()} failed.");

        return $failed->isEmpty();
    }
}
