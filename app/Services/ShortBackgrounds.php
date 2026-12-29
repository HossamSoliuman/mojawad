<?php

namespace App\Services;

use App\Models\Tilawa;
use App\Models\VideoClip;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The still photos a short can stand on: the bundled mosque photos, photos
 * uploaded in the editor and the qari's own portrait. A background is stored
 * on the clip as a key: "library:<file>", "upload:<file>" or "qari". A bare
 * file name (older auto shorts) means a library photo.
 */
class ShortBackgrounds
{
    public const UPLOAD_DIR = 'clips/backgrounds';

    public const QARI = 'qari';

    /**
     * Every background on offer for a recitation, library first, then the
     * uploads (newest first) and the qari portrait.
     *
     * @return list<array{key: string, url: string, kind: string, name: string}>
     */
    public function all(?Tilawa $tilawa = null): array
    {
        $items = [];

        foreach ($this->libraryNames() as $name) {
            $items[] = ['key' => 'library:'.$name, 'url' => $this->libraryUrl($name), 'kind' => 'library', 'name' => $name];
        }

        foreach ($this->uploadNames() as $name) {
            $items[] = ['key' => 'upload:'.$name, 'url' => Storage::disk(config('clips.disk'))->url(self::UPLOAD_DIR.'/'.$name), 'kind' => 'upload', 'name' => $name];
        }

        if ($tilawa?->qari?->image && is_file($this->qariPath($tilawa))) {
            $items[] = ['key' => self::QARI, 'url' => $tilawa->qari->image_url, 'kind' => 'qari', 'name' => (string) $tilawa->qari->name];
        }

        return $items;
    }

    /**
     * How many shorts stand on each background, by key: all of them, and
     * those whose video is not made yet.
     *
     * @return array<string, array{total: int, unmade: int}>
     */
    public function usage(): array
    {
        $usage = [];

        $clips = VideoClip::query()
            ->whereIn('template', ['mosque', 'still'])
            ->select(['status', 'background_path', 'edit->background as edit_background'])
            ->toBase()
            ->get();

        foreach ($clips as $clip) {
            $key = $clip->edit_background ?? $clip->background_path;

            if ($key === null || $key === '') {
                continue;
            }

            $key = $this->fullKey($key);
            $usage[$key] ??= ['total' => 0, 'unmade' => 0];
            $usage[$key]['total']++;
            $usage[$key]['unmade'] += $clip->status === 'completed' ? 0 : 1;
        }

        return $usage;
    }

    /**
     * The photo file behind a key, or null when it is gone.
     */
    public function path(?string $key, ?Tilawa $tilawa = null): ?string
    {
        if ($key === null || $key === '') {
            return null;
        }

        if ($key === self::QARI) {
            $path = $tilawa ? $this->qariPath($tilawa) : null;

            return $path !== null && is_file($path) ? $path : null;
        }

        [$kind, $name] = str_contains($key, ':') ? explode(':', $key, 2) : ['library', $key];
        $name = basename($name);

        $path = match ($kind) {
            'library' => $this->libraryDir().'/'.$name,
            'upload' => Storage::disk(config('clips.disk'))->path(self::UPLOAD_DIR.'/'.$name),
            default => null,
        };

        return $path !== null && is_file($path) ? $path : null;
    }

    public function url(?string $key, ?Tilawa $tilawa = null): ?string
    {
        if ($this->path($key, $tilawa) === null) {
            return null;
        }

        if ($key === self::QARI) {
            return $tilawa?->qari?->image_url;
        }

        [$kind, $name] = str_contains((string) $key, ':') ? explode(':', (string) $key, 2) : ['library', (string) $key];

        return $kind === 'upload'
            ? Storage::disk(config('clips.disk'))->url(self::UPLOAD_DIR.'/'.basename($name))
            : $this->libraryUrl(basename($name));
    }

    /**
     * Turn whatever a clip holds into a key that resolves, falling back to
     * the library photo picked by the seed.
     */
    public function resolveKey(?string $key, ?Tilawa $tilawa, int $seed = 0): ?string
    {
        if ($this->path($key, $tilawa) !== null) {
            return $this->fullKey((string) $key);
        }

        $library = $this->libraryNames();

        return $library === [] ? null : 'library:'.$library[$seed % count($library)];
    }

    /**
     * Keep an uploaded photo for every short to use.
     */
    public function store(UploadedFile $file): string
    {
        $name = Str::uuid()->toString().'.'.strtolower($file->extension() ?: 'jpg');

        Storage::disk(config('clips.disk'))->putFileAs(self::UPLOAD_DIR, $file, $name);

        return 'upload:'.$name;
    }

    /**
     * Remove an uploaded photo. Library photos and portraits stay.
     */
    public function remove(string $key): bool
    {
        if (! str_starts_with($key, 'upload:')) {
            return false;
        }

        return Storage::disk(config('clips.disk'))->delete(self::UPLOAD_DIR.'/'.basename(substr($key, 7)));
    }

    /**
     * The bundled photos, in a stable order.
     *
     * @return list<string>
     */
    public function libraryNames(): array
    {
        $directory = $this->libraryDir();

        if (! is_dir($directory)) {
            return [];
        }

        return collect(File::files($directory))
            ->filter(fn ($file) => in_array(strtolower($file->getExtension()), ['jpg', 'jpeg', 'png', 'webp'], true))
            ->map(fn ($file) => $file->getFilename())
            ->sort()
            ->values()
            ->all();
    }

    public function libraryPath(string $name): ?string
    {
        $path = $this->libraryDir().'/'.basename($name);

        return is_file($path) ? $path : null;
    }

    /**
     * Older auto shorts hold a bare file name, which means a library photo.
     */
    private function fullKey(string $key): string
    {
        return str_contains($key, ':') || $key === self::QARI ? $key : 'library:'.basename($key);
    }

    private function libraryUrl(string $name): string
    {
        return route('admin.make.shorts.background', ['name' => $name]);
    }

    private function libraryDir(): string
    {
        return (string) config('clips.backgrounds.mosque');
    }

    /**
     * @return list<string>
     */
    private function uploadNames(): array
    {
        $disk = Storage::disk(config('clips.disk'));

        return collect($disk->files(self::UPLOAD_DIR))
            ->sortByDesc(fn (string $path) => $disk->lastModified($path))
            ->map(fn (string $path) => basename($path))
            ->values()
            ->all();
    }

    private function qariPath(Tilawa $tilawa): ?string
    {
        return $tilawa->qari?->image ? Storage::disk(config('clips.disk'))->path($tilawa->qari->image) : null;
    }
}
