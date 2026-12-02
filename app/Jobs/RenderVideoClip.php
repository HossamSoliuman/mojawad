<?php

namespace App\Jobs;

use App\Models\Tilawa;
use App\Models\VideoClip;
use App\Services\ShortBackgrounds;
use App\Services\ShortSubtitleWriter;
use App\Support\ShortCaptions;
use App\Support\ShortEdit;
use App\Support\ShortLook;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class RenderVideoClip implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $clipId) {}

    public function handle(): void
    {
        $clip = VideoClip::with('tilawa.qari')->find($this->clipId);

        if ($clip === null || $clip->status === 'completed') {
            return;
        }

        $clip->update(['status' => 'processing', 'error' => null]);

        $tilawa = $clip->tilawa;

        if ($tilawa === null) {
            throw new RuntimeException('The tilawa for this clip no longer exists.');
        }

        $disk = Storage::disk(config('clips.disk'));
        $audioPath = $disk->path($tilawa->audio_path);

        if (! is_file($audioPath)) {
            throw new RuntimeException("Source audio not found: {$tilawa->audio_path}");
        }

        $still = $clip->usesStillLook();
        $edit = ShortEdit::forClip($clip);
        $duration = $still
            ? min($edit->length(), (float) config('clips.max_duration'))
            : min((int) $clip->clip_duration, (int) config('clips.max_duration'));

        if ($duration <= 0) {
            throw new RuntimeException('The short has no audio left after its cuts.');
        }

        $outputRelative = config('clips.output_dir').'/'.Str::uuid()->toString().'.mp4';
        $posterRelative = config('clips.poster_dir').'/'.Str::uuid()->toString().'.jpg';

        $disk->makeDirectory(config('clips.output_dir'));
        $disk->makeDirectory(config('clips.poster_dir'));

        $outputPath = $disk->path($outputRelative);
        $posterPath = $disk->path($posterRelative);

        if ($still) {
            $this->renderStill($clip, $tilawa, $edit, $audioPath, $outputPath, $duration);
        } else {
            $this->runFfmpeg($this->buildRenderCommand($clip, $tilawa, $audioPath, $outputPath, (int) $duration));
        }

        if (! is_file($outputPath)) {
            throw new RuntimeException('ffmpeg produced no output file.');
        }

        $this->runFfmpeg($this->buildPosterCommand($outputPath, $posterPath, $still ? min(3, $duration / 3) : 1));

        if (! $clip->stillExists()) {
            $disk->delete([$outputRelative, $posterRelative]);

            return;
        }

        $previous = array_filter([$clip->output_path, $clip->poster_path]);

        $clip->update([
            'status' => 'completed',
            'output_path' => $outputRelative,
            'poster_path' => is_file($posterPath) ? $posterRelative : null,
            'duration' => (int) round($duration),
            'error' => null,
        ]);

        if ($previous !== []) {
            $disk->delete($previous);
        }
    }

    /**
     * @param  list<string>  $command
     */
    private function runFfmpeg(array $command, ?string $workingDirectory = null): void
    {
        $process = Process::timeout((int) config('clips.render_timeout'));

        if ($workingDirectory !== null) {
            $process = $process->path($workingDirectory);
        }

        $result = $process->run($command);

        if (! $result->successful()) {
            throw new RuntimeException('ffmpeg failed: '.trim($result->errorOutput() ?: $result->output()));
        }
    }

    /**
     * Compose the sharp cover background, scaled to fill the frame (or a solid
     * dark fallback when no cover resolves), with the browser-captured overlay
     * PNG — which carries the legibility gradient and text — and the trimmed,
     * loudness-normalised audio.
     *
     * @return list<string>
     */
    private function buildRenderCommand(VideoClip $clip, Tilawa $tilawa, string $audioPath, string $outputPath, int $duration): array
    {
        $width = (int) config('clips.width');
        $height = (int) config('clips.height');
        $fps = (int) config('clips.fps');

        $overlayPath = $clip->overlay_path
            ? Storage::disk(config('clips.disk'))->path($clip->overlay_path)
            : null;
        $hasOverlay = $overlayPath !== null && is_file($overlayPath);

        $coverPath = $this->resolveCoverPath($tilawa);
        $useCover = $coverPath !== null;

        $args = [
            config('youtube.ffmpeg_path'),
            '-y',
            '-ss', (string) $clip->clip_start,
            '-t', (string) $duration,
            '-i', $audioPath,
        ];

        if ($hasOverlay) {
            array_push($args, '-loop', '1', '-i', $overlayPath);
        }

        if ($useCover) {
            array_push($args, '-loop', '1', '-i', $coverPath);
        }

        $overlayIndex = 1;
        $coverIndex = $hasOverlay ? 2 : 1;

        $filters = [];

        if ($useCover) {
            $filters[] = "[{$coverIndex}:v]scale={$width}:{$height}:force_original_aspect_ratio=increase,crop={$width}:{$height},format=rgba[bg]";
        } else {
            $filters[] = "color=c=0x0b0f14:s={$width}x{$height}:d={$duration}[bg]";
        }

        if ($hasOverlay) {
            $filters[] = "[bg][{$overlayIndex}:v]overlay=0:0[v]";
        } else {
            $filters[] = '[bg]null[v]';
        }

        array_push($args, '-filter_complex', implode(';', $filters));

        return array_merge($args, [
            '-map', '[v]',
            '-map', '0:a',
            '-af', 'loudnorm',
            '-c:v', 'libx264',
            '-preset', 'veryfast',
            '-pix_fmt', 'yuv420p',
            '-r', (string) $fps,
            '-c:a', 'aac',
            '-b:a', '192k',
            '-t', (string) $duration,
            '-shortest',
            $outputPath,
        ]);
    }

    /**
     * The still look shared by auto and edited shorts: one photo that never
     * moves, darkened for legibility, with the qari, surah and recited words
     * burned in by libass, over the audio as cut in the editor. ffmpeg runs
     * inside a scratch directory holding the script and the fonts so the
     * filter needs no escaped absolute paths.
     */
    private function renderStill(VideoClip $clip, Tilawa $tilawa, ShortEdit $edit, string $audioPath, string $outputPath, float $duration): void
    {
        $workDir = storage_path('app/clip-work/'.Str::uuid()->toString());
        File::ensureDirectoryExists($workDir.'/fonts');

        try {
            foreach (File::files(config('clips.fonts_dir')) as $font) {
                if (in_array(strtolower($font->getExtension()), ['ttf', 'otf'], true)) {
                    File::copy($font->getPathname(), $workDir.'/fonts/'.$font->getFilename());
                }
            }

            $surahNumber = (int) ($clip->subtitles['surah'] ?? $tilawa->surah_number) ?: null;
            $look = ShortLook::from(is_array($clip->edit) ? $clip->edit : [], $tilawa, $surahNumber);
            $writer = app(ShortSubtitleWriter::class);
            $words = $clip->subtitles['words'] ?? null;

            File::put($workDir.'/subs.ass', is_array($words)
                ? $writer->wordsAss(ShortCaptions::lines($words, $edit, $look['subtitle']['per_line']), $look, $duration)
                : $writer->ass(
                    $clip->subtitles['cues'] ?? [],
                    $look['show']['qari'] ? $look['texts']['qari'] : '',
                    $look['show']['surah'] ? $look['texts']['surah'] : '',
                    $duration,
                ));

            $background = app(ShortBackgrounds::class)->path(
                app(ShortBackgrounds::class)->resolveKey($look['background'] ?? $clip->background_path, $tilawa, $clip->id),
                $tilawa,
            ) ?? $this->resolveCoverPath($tilawa);

            $this->runFfmpeg($this->buildStillCommand($edit, $look, $background, $audioPath, $outputPath, $duration), $workDir);
        } finally {
            File::deleteDirectory($workDir);
        }
    }

    /**
     * The photo is scaled to fill the frame, cropped around its focus point,
     * darkened once and then held as a single frame; only the subtitles
     * change from frame to frame.
     *
     * @param  array{focus: array{0: float, 1: float}, dim: float}  $look
     * @return list<string>
     */
    private function buildStillCommand(ShortEdit $edit, array $look, ?string $background, string $audioPath, string $outputPath, float $duration): array
    {
        $width = (int) config('clips.width');
        $height = (int) config('clips.height');
        $fps = (int) config('clips.fps');
        $light = round(1 - $look['dim'], 3);
        [$focusX, $focusY] = $look['focus'];

        $args = [
            config('youtube.ffmpeg_path'),
            '-y',
            '-ss', (string) $edit->in,
            '-t', (string) round($edit->out - $edit->in, 3),
            '-i', $audioPath,
        ];

        if ($background !== null) {
            array_push($args, '-i', $background);
            $base = "[1:v]scale={$width}:{$height}:force_original_aspect_ratio=increase,"
                ."crop={$width}:{$height}:(iw-{$width})*{$focusX}:(ih-{$height})*{$focusY},"
                ."format=rgb24,colorchannelmixer=rr={$light}:gg={$light}:bb={$light},eq=saturation=1.1,vignette=PI/4.5,"
                ."loop=loop=-1:size=1:start=0,fps={$fps}";
        } else {
            $base = "color=c=0x0b0f14:s={$width}x{$height}:r={$fps}:d={$duration}";
        }

        $filter = $base.',ass=subs.ass:fontsdir=fonts:shaping=complex,format=yuv420p[v];'
            .$edit->audioGraph('0:a', 'a');

        return array_merge($args, [
            '-filter_complex', $filter,
            '-map', '[v]',
            '-map', '[a]',
            '-c:v', 'libx264',
            '-preset', 'veryfast',
            '-tune', 'stillimage',
            '-crf', '21',
            '-pix_fmt', 'yuv420p',
            '-r', (string) $fps,
            '-c:a', 'aac',
            '-b:a', '192k',
            '-t', (string) round($duration, 3),
            '-movflags', '+faststart',
            $outputPath,
        ]);
    }

    /**
     * @return list<string>
     */
    private function buildPosterCommand(string $outputPath, string $posterPath, float $at = 1): array
    {
        return [
            config('youtube.ffmpeg_path'),
            '-y',
            '-ss', (string) $at,
            '-i', $outputPath,
            '-frames:v', '1',
            '-q:v', '3',
            $posterPath,
        ];
    }

    /**
     * Resolve a local image for the "cover-blur" background, mirroring the
     * fallback chain of Tilawa::cover_url (own cover → qari image → default
     * cover) so the rendered video matches the editor preview. Most tilawat
     * have no own cover_image and rely on the qari image, so checking only
     * cover_image left the render falling back to the waveform. Returns null
     * only when no usable local image exists.
     */
    private function resolveCoverPath(Tilawa $tilawa): ?string
    {
        $disk = Storage::disk(config('clips.disk'));

        $candidates = [];

        if ($tilawa->cover_image) {
            $candidates[] = public_path('storage/'.$tilawa->cover_image);
        }

        if ($tilawa->qari?->image) {
            $candidates[] = $disk->path($tilawa->qari->image);
        }

        $candidates[] = public_path('images/default-cover.jpg');

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    public function failed(Throwable $exception): void
    {
        VideoClip::find($this->clipId)?->update([
            'status' => 'failed',
            'error' => Str::limit($exception->getMessage(), 1000),
        ]);
    }
}
