<?php

namespace App\Services;

use App\Models\Tilawa;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class CardVideoRenderer
{
    public function __construct(private VideoCardService $cards) {}

    /**
     * Full-length branded video built from the video card: the finished card
     * image is held as a still frame for the whole recitation, so the video
     * looks exactly like the editor's preview.
     *
     * @return array{video: string, card_image: string}
     */
    public function render(Tilawa $tilawa): array
    {
        $disk = Storage::disk(config('publishing.disk'));

        $audioAbs = $disk->path($tilawa->master_audio_path ?: $tilawa->audio_path);
        if (! is_file($audioAbs)) {
            throw new RuntimeException("Audio not found for tilawa {$tilawa->id}.");
        }

        $data = $this->cards->dataFor($tilawa);

        $photoAbs = $tilawa->qari?->image ? $disk->path($tilawa->qari->image) : null;
        if ($photoAbs !== null && ! is_file($photoAbs)) {
            $photoAbs = null;
        }

        $cardRelative = $this->cards->renderCard([
            'tilawaTitle' => $data['tilawaTitle'],
            'qariName' => $data['qariName'],
            'surahName' => $data['surahName'],
            'extraText' => $data['extraText'],
            'rareBadge' => $data['rareBadge'],
            'qariImage' => $this->cards->dataUri($photoAbs),
        ]);

        $disk->makeDirectory(config('publishing.video_dir'));
        $videoRelative = config('publishing.video_dir').'/'.Str::uuid()->toString().'.mp4';

        $subtitleAbs = $tilawa->subtitle_path ? $disk->path($tilawa->subtitle_path) : null;
        if ($subtitleAbs !== null && ! is_file($subtitleAbs)) {
            $subtitleAbs = null;
        }

        $command = $this->buildCommand($audioAbs, $disk->path($cardRelative), $subtitleAbs, $disk->path($videoRelative));

        $result = Process::timeout((int) config('publishing.render_timeout'))->run($command);

        if (! $result->successful() || ! $disk->exists($videoRelative)) {
            throw new RuntimeException('ffmpeg card video render failed: '.trim($result->errorOutput() ?: $result->output()));
        }

        return ['video' => $videoRelative, 'card_image' => $cardRelative];
    }

    /**
     * Audio first, then the card image looped as a still frame.
     *
     * @return list<string>
     */
    public function buildCommand(string $audioAbs, string $cardAbs, ?string $subtitleAbs, string $outAbs): array
    {
        $fps = (string) (int) config('publishing.video.fps');

        return [
            config('youtube.ffmpeg_path'), '-y',
            '-i', $audioAbs,
            '-loop', '1', '-framerate', $fps, '-i', $cardAbs,
            '-filter_complex', $this->filterComplex($subtitleAbs),
            '-map', '[v]',
            '-map', '0:a',
            '-c:v', 'libx264',
            '-preset', (string) config('publishing.video.preset'),
            '-tune', 'stillimage',
            '-r', $fps,
            '-c:a', 'aac',
            '-b:a', '192k',
            '-shortest',
            $outAbs,
        ];
    }

    /**
     * The still card at the video size, with the ayah subtitles burned in
     * when the recitation has them. The card is decoded once and that frame
     * repeated, which is several times faster than reading it for every frame.
     */
    public function filterComplex(?string $subtitleAbs): string
    {
        $w = (int) config('publishing.video.width');
        $h = (int) config('publishing.video.height');
        $fps = (int) config('publishing.video.fps');

        $filters = ["[1:v]scale={$w}:{$h},setsar=1,format=yuv420p,trim=end_frame=1,loop=loop=-1:size=1:start=0,setpts=N/{$fps}/TB[card]"];
        $base = '[card]';

        if ($subtitleAbs !== null) {
            $escaped = str_replace([':', '\\'], ['\\:', '/'], $subtitleAbs);
            $style = config('publishing.subtitles.burn_style');
            $filters[] = "{$base}subtitles='{$escaped}':force_style='{$style}'[subbed]";
            $base = '[subbed]';
        }

        $filters[] = "{$base}format=yuv420p[v]";

        return implode(';', $filters);
    }
}
