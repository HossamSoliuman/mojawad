<?php

namespace App\Console\Commands;

use App\Models\Tilawa;
use App\Models\TilawatSource;
use App\Services\SourceCleanService;
use getID3;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Older imports re-encoded every library recitation at 160–192 kbps although
 * the originals are mostly 64 kbps, which made the files bigger without making
 * them sound better. This rebuilds each recitation's audio from its original
 * in the recitations library with a stream copy, in place, so paths, durations
 * and everything rendered from them stay valid.
 */
class ShrinkTilawaAudio extends Command
{
    protected $signature = 'tilawat:shrink-audio {--dry-run : List the files and the space saved without changing them}';

    protected $description = 'Rebuild imported recitation audio from its library original so it is no bigger than the original';

    /** Largest length difference, in seconds, still accepted as the same recording. */
    private const DURATION_TOLERANCE = 2.0;

    public function handle(SourceCleanService $cleaner): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $disk = Storage::disk(config('publishing.disk'));
        $library = Storage::disk(config('publishing.library_disk'));

        $savedBytes = 0;
        $shrunk = 0;
        $skipped = ['no original' => 0, 'already small' => 0, 'different length' => 0, 'failed' => 0];
        $coveredTilawaIds = [];

        TilawatSource::query()
            ->where('source_type', 'library')
            ->where('status', 'completed')
            ->whereNotNull('tilawa_id')
            ->with('tilawa')
            ->chunkById(100, function ($sources) use ($cleaner, $dryRun, $disk, $library, &$savedBytes, &$shrunk, &$skipped, &$coveredTilawaIds): void {
                foreach ($sources as $source) {
                    $tilawa = $source->tilawa;

                    if ($tilawa === null || ! $disk->exists($tilawa->audio_path)) {
                        continue;
                    }

                    $coveredTilawaIds[] = $tilawa->id;
                    $originalPath = $library->path($source->source_url);
                    $currentPath = $disk->path($tilawa->audio_path);

                    if (! is_file($originalPath)) {
                        $skipped['no original']++;

                        continue;
                    }

                    $currentBytes = filesize($currentPath);

                    if ($currentBytes <= filesize($originalPath)) {
                        $skipped['already small']++;

                        continue;
                    }

                    $currentSeconds = $this->seconds($currentPath);

                    if (abs($this->seconds($originalPath) - $currentSeconds) > self::DURATION_TOLERANCE) {
                        $skipped['different length']++;
                        $this->components->warn("#{$tilawa->id} {$tilawa->audio_path}: the original has a different length, left as it is.");

                        continue;
                    }

                    if ($dryRun) {
                        $newBytes = filesize($originalPath);
                    } else {
                        try {
                            $newBytes = $this->replaceFromOriginal($cleaner, $originalPath, $currentPath, $currentSeconds);
                        } catch (Throwable $e) {
                            $skipped['failed']++;
                            $this->components->error("#{$tilawa->id} {$tilawa->audio_path}: {$e->getMessage()}");

                            continue;
                        }
                    }

                    $shrunk++;
                    $savedBytes += $currentBytes - $newBytes;
                    $this->line(sprintf('#%d %s: %s -> %s', $tilawa->id, $tilawa->audio_path, $this->megabytes($currentBytes), $this->megabytes($newBytes)));
                }
            });

        $uncovered = Tilawa::query()->whereNotIn('id', $coveredTilawaIds)->count();

        $this->newLine();
        $this->info(sprintf('%d files %s, %.2f GB saved.', $shrunk, $dryRun ? 'would shrink' : 'shrunk', $savedBytes / 1024 ** 3));

        foreach ($skipped as $reason => $count) {
            if ($count > 0) {
                $this->line("Skipped ({$reason}): {$count}");
            }
        }

        if ($uncovered > 0) {
            $this->line("Recitations with no library original, left as they are: {$uncovered}");
        }

        return $skipped['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Copy the original into a temporary file beside the current one, check it
     * is the same recording, then swap it in so a failure never leaves a
     * recitation without audio.
     */
    private function replaceFromOriginal(SourceCleanService $cleaner, string $originalPath, string $currentPath, float $currentSeconds): int
    {
        $temporaryPath = $currentPath.'.shrink.mp3';

        try {
            $cleaner->clean($originalPath, $temporaryPath);

            if (abs($this->seconds($temporaryPath) - $currentSeconds) > self::DURATION_TOLERANCE) {
                throw new RuntimeException('the rebuilt file has a different length, left as it is.');
            }

            if (! rename($temporaryPath, $currentPath)) {
                throw new RuntimeException('the rebuilt file could not replace the current one.');
            }
        } finally {
            File::delete($temporaryPath);
        }

        clearstatcache(true, $currentPath);

        return filesize($currentPath);
    }

    private function seconds(string $absolutePath): float
    {
        $info = (new getID3)->analyze($absolutePath);

        return (float) ($info['playtime_seconds'] ?? 0);
    }

    private function megabytes(int $bytes): string
    {
        return sprintf('%.1f MB', $bytes / 1024 ** 2);
    }
}
