<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use RuntimeException;

class SourceCleanService
{
    /**
     * Strip any foreign branding from an uploaded source into a clean MP3:
     *
     *   -map 0:a          keep only audio streams → drops any embedded cover/APIC
     *   -map_metadata -1  drop all ID3 tags left by the original publisher
     *   -vn               guarantee no video/thumbnail survives
     *
     * An MP3 source is stream-copied, so the audio keeps its original quality
     * and size. Re-encoding a 64 kbps recitation at a higher bitrate only made
     * the file bigger. Anything the MP3 container can't hold as-is (AAC or
     * Opus from YouTube, WAV, a damaged stream) is encoded instead.
     */
    public function clean(string $sourceAbsPath, string $outAbsPath): void
    {
        if (! is_file($sourceAbsPath)) {
            throw new RuntimeException("Source audio not found: {$sourceAbsPath}");
        }

        $command = [
            config('youtube.ffmpeg_path'),
            '-y',
            '-i', $sourceAbsPath,
            '-map', '0:a',
            '-map_metadata', '-1',
            '-vn',
        ];

        try {
            $this->runFfmpeg([...$command, '-c:a', 'copy', $outAbsPath]);
        } catch (RuntimeException) {
            $this->runFfmpeg([
                ...$command,
                '-c:a', 'libmp3lame',
                '-b:a', (string) config('publishing.clean_bitrate'),
                $outAbsPath,
            ]);
        }

        if (! is_file($outAbsPath)) {
            throw new RuntimeException('ffmpeg produced no cleaned output file.');
        }
    }

    /**
     * @param  list<string>  $command
     */
    private function runFfmpeg(array $command): void
    {
        $result = Process::timeout((int) config('publishing.render_timeout'))->run($command);

        if (! $result->successful()) {
            throw new RuntimeException('ffmpeg failed: '.trim($result->errorOutput() ?: $result->output()));
        }
    }
}
