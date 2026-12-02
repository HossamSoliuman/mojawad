<?php

namespace App\Services;

use App\Models\Tilawa;
use App\Support\ShortEdit;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The audio of a short as cut in the editor, made by ffmpeg the same way
 * the render makes it: a light copy the editor plays back gaplessly, and a
 * mono copy sent for transcription.
 */
class ShortAudio
{
    public const PREVIEW_DIR = 'clips/previews';

    /** Preview files older than this are cleared away. */
    private const PREVIEW_TTL = 21600;

    /**
     * The public URL of a preview of the cut, made once per distinct cut.
     */
    public function preview(Tilawa $tilawa, ShortEdit $edit): string
    {
        $disk = Storage::disk(config('clips.disk'));
        $relative = self::PREVIEW_DIR.'/'.$tilawa->id.'-'.substr($edit->key(), 0, 16).'.mp3';

        if (! $disk->exists($relative)) {
            $disk->makeDirectory(self::PREVIEW_DIR);
            $this->prune();
            $this->render($tilawa, $edit, $disk->path($relative), ['-ac', '2', '-ar', '44100', '-b:a', '128k'], loudnorm: false);
        }

        return $disk->url($relative);
    }

    /**
     * A temporary mono copy for transcription. The caller removes it.
     */
    public function transcriptionCopy(Tilawa $tilawa, ShortEdit $edit): string
    {
        $base = tempnam(sys_get_temp_dir(), 'short');
        $path = $base.'.mp3';
        @unlink($base);

        $this->render($tilawa, $edit, $path, ['-ac', '1', '-ar', '16000', '-b:a', '64k'], loudnorm: false, fades: false);

        return $path;
    }

    /**
     * @param  list<string>  $format
     */
    private function render(Tilawa $tilawa, ShortEdit $edit, string $outputPath, array $format, bool $loudnorm, bool $fades = true): void
    {
        $source = Storage::disk(config('clips.disk'))->path((string) $tilawa->audio_path);

        if (! is_file($source)) {
            throw new RuntimeException("Source audio not found: {$tilawa->audio_path}");
        }

        if ($edit->length() <= 0) {
            throw new RuntimeException('The short has no audio left after its cuts.');
        }

        $result = Process::timeout(300)->run(array_merge([
            config('youtube.ffmpeg_path'),
            '-hide_banner',
            '-loglevel', 'error',
            '-y',
            '-ss', (string) $edit->in,
            '-t', (string) round($edit->out - $edit->in, 3),
            '-i', $source,
            '-filter_complex', $edit->audioGraph('0:a', 'a', $fades ? 0.3 : 0, $fades ? 1.5 : 0, $loudnorm),
            '-map', '[a]',
        ], $format, ['-f', 'mp3', $outputPath]));

        if (! $result->successful()) {
            throw new RuntimeException('ffmpeg could not cut the short: '.trim($result->errorOutput()));
        }
    }

    private function prune(): void
    {
        $directory = Storage::disk(config('clips.disk'))->path(self::PREVIEW_DIR);

        foreach (File::files($directory) as $file) {
            if ($file->getMTime() < time() - self::PREVIEW_TTL) {
                File::delete($file->getPathname());
            }
        }
    }
}
