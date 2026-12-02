<?php

namespace App\Services;

use App\Models\Tilawa;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The loudness envelope of a recitation, read once by ffmpeg and kept on
 * disk, so the short editor can draw the waveform of an hour-long file
 * without the browser decoding it. One byte per hundredth of a second.
 */
class AudioPeaks
{
    public const RATE = 100;

    /**
     * The envelope file of the recitation, made on first use.
     */
    public function path(Tilawa $tilawa): string
    {
        $audio = Storage::disk(config('clips.disk'))->path((string) $tilawa->audio_path);

        if (! is_file($audio)) {
            throw new RuntimeException("Source audio not found: {$tilawa->audio_path}");
        }

        $directory = storage_path('app/clip-peaks');
        $path = $directory.'/'.$tilawa->id.'-'.substr(md5($tilawa->audio_path.'|'.filesize($audio).'|'.filemtime($audio)), 0, 12).'.bin';

        if (is_file($path)) {
            return $path;
        }

        File::ensureDirectoryExists($directory);

        foreach (File::glob($directory.'/'.$tilawa->id.'-*.bin') as $stale) {
            File::delete($stale);
        }

        File::put($path, $this->envelope($audio));

        return $path;
    }

    /**
     * Mean loudness per 1/RATE second, scaled to a byte against the loud end
     * of the recitation so quiet and loud recordings draw alike.
     */
    private function envelope(string $audio): string
    {
        $raw = tempnam(sys_get_temp_dir(), 'peaks');

        try {
            $result = Process::timeout(600)->run([
                config('youtube.ffmpeg_path'),
                '-hide_banner',
                '-loglevel', 'error',
                '-y',
                '-i', $audio,
                '-ac', '1',
                '-af', 'aresample=2000:filter_size=8,aeval=exprs=abs(val(0)),aresample='.self::RATE.':filter_size=8',
                '-f', 'f32le',
                $raw,
            ]);

            if (! $result->successful()) {
                throw new RuntimeException('ffmpeg could not read the recitation: '.trim($result->errorOutput()));
            }

            $values = array_values(unpack('g*', (string) file_get_contents($raw)) ?: []);
        } finally {
            @unlink($raw);
        }

        if ($values === []) {
            return '';
        }

        $sorted = $values;
        sort($sorted);
        $loud = max(1e-6, $sorted[(int) floor((count($sorted) - 1) * 0.995)]);

        $bytes = '';

        foreach (array_chunk($values, 8192) as $chunk) {
            $bytes .= pack('C*', ...array_map(fn (float $value) => (int) min(255, round(max(0.0, $value) / $loud * 230)), $chunk));
        }

        return $bytes;
    }
}
