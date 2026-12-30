<?php

namespace App\Jobs;

use App\Models\VideoClip;
use App\Services\ShortBackgrounds;
use App\Services\ShortReader;
use App\Services\ShortSubtitles;
use App\Support\ShortPassage;
use App\Support\ShortTheme;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Time the words of a short made in the editor, have them read for its texts
 * and its background, then render it when asked.
 */
class PrepareShortSubtitles implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public int $clipId, public bool $render = false) {}

    public function handle(ShortSubtitles $subtitles, ShortReader $reader, ShortBackgrounds $backgrounds): void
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
        $reading = $reader->read(ShortPassage::of($timed['surah'], $timed['words']));

        if (! $clip->stillExists()) {
            return;
        }

        $clip->refresh();
        $background = $reading->theme === null ? null : $this->background($clip, $reading->theme, $backgrounds);

        $clip->update([
            'subtitles' => $timed + $reading->toArray() + ['background' => $background],
            ...($background === null ? [] : [
                'background_path' => $background,
                'edit' => array_merge((array) $clip->edit, ['background' => $background]),
            ]),
        ]);

        if ($this->render) {
            RenderVideoClip::dispatchSync($clip->id);
        }
    }

    /**
     * The photo that suits the theme, unless one was picked by hand.
     */
    private function background(VideoClip $clip, ShortTheme $theme, ShortBackgrounds $backgrounds): ?string
    {
        $edit = (array) $clip->edit;

        return ($edit['background_auto'] ?? false)
            ? $backgrounds->forTheme($theme, $edit['background'] ?? null, $clip->id)
            : null;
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
