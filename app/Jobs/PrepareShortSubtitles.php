<?php

namespace App\Jobs;

use App\Models\VideoClip;
use App\Services\ShortSubtitles;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Time the words of a short made in the editor, then render it when asked.
 */
class PrepareShortSubtitles implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public int $clipId, public bool $render = false) {}

    public function handle(ShortSubtitles $subtitles): void
    {
        $clip = VideoClip::with('tilawa.qari')->find($this->clipId);

        if ($clip === null) {
            return;
        }

        $clip->update([
            'subtitles' => array_merge((array) $clip->subtitles, ['state' => 'working', 'error' => null]),
            ...($this->render ? ['status' => 'processing', 'error' => null] : []),
        ]);

        $timed = $subtitles->generate($clip);

        if (! $clip->stillExists()) {
            return;
        }

        $clip->refresh()->update(['subtitles' => $timed]);

        if ($this->render) {
            RenderVideoClip::dispatchSync($clip->id);
        }
    }

    public function failed(Throwable $exception): void
    {
        $clip = VideoClip::find($this->clipId);

        if ($clip === null) {
            return;
        }

        $message = Str::limit($exception->getMessage(), 1000);
        $subtitles = (array) $clip->subtitles;

        if (($subtitles['state'] ?? null) === 'working') {
            $subtitles = array_merge($subtitles, ['state' => 'failed', 'error' => $message]);
        }

        $clip->update([
            'subtitles' => $subtitles,
            ...($this->render ? ['status' => 'failed', 'error' => $message] : []),
        ]);
    }
}
