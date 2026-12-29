<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\Tilawa;
use App\Models\VideoClip;
use App\Support\ShortTheme;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The still photos a short can stand on: the bundled mosque photos, photos
 * uploaded in the editor and the qari's own portrait. A background is stored
 * on the clip as a key: "library:<file>", "upload:<file>" or "qari". A bare
 * file name (older auto shorts) means a library photo. Every photo belongs to
 * one theme, so a short can stand on one that suits its ayat.
 */
class ShortBackgrounds
{
    public const UPLOAD_DIR = 'clips/backgrounds';

    public const QARI = 'qari';

    /**
     * The setting that lists the bundled photos the admin removed. Their files
     * belong to the code, so they stay on disk and are only left out.
     */
    private const REMOVED_LIBRARY = 'shorts.removed_library_photos';

    /** The setting that holds the theme of each photo, by its key. */
    private const THEMES = 'shorts.photo_themes';

    /**
     * Every background on offer for a recitation, library first, then the
     * uploads (newest first) and the qari portrait.
     *
     * @return list<array{key: string, url: string, kind: string, name: string, theme: ?string}>
     */
    public function all(?Tilawa $tilawa = null): array
    {
        $items = [];
        $themes = $this->themes();

        foreach ($this->libraryNames() as $name) {
            $items[] = ['key' => 'library:'.$name, 'url' => $this->libraryUrl($name), 'kind' => 'library', 'name' => $name, 'theme' => $themes['library:'.$name] ?? ShortTheme::General->value];
        }

        foreach ($this->uploadNames() as $name) {
            $items[] = ['key' => 'upload:'.$name, 'url' => Storage::disk(config('clips.disk'))->url(self::UPLOAD_DIR.'/'.$name), 'kind' => 'upload', 'name' => $name, 'theme' => $themes['upload:'.$name] ?? ShortTheme::General->value];
        }

        if ($tilawa?->qari?->image && is_file($this->qariPath($tilawa))) {
            $items[] = ['key' => self::QARI, 'url' => $tilawa->qari->image_url, 'kind' => 'qari', 'name' => (string) $tilawa->qari->name, 'theme' => null];
        }

        return $items;
    }

    /**
     * The photo a short of this theme stands on. The one it has already stays
     * when it belongs to the theme; otherwise it is the one the fewest shorts
     * use. A theme without photos falls back to the general ones.
     */
    public function forTheme(ShortTheme $theme, ?string $current, int $seed = 0): ?string
    {
        $photos = collect($this->all());
        $pool = $photos->where('theme', $theme->value);
        $pool = $pool->isEmpty() ? $photos->where('theme', ShortTheme::General->value) : $pool;
        $keys = ($pool->isEmpty() ? $photos : $pool)->pluck('key');

        if ($current !== null && $keys->contains($this->fullKey($current))) {
            return $this->fullKey($current);
        }

        if ($keys->isEmpty()) {
            return null;
        }

        $usage = $this->usage();
        $uses = $keys->mapWithKeys(fn (string $key) => [$key => $usage[$key]['total'] ?? 0]);
        $fresh = $uses->filter(fn (int $count) => $count === $uses->min())->keys();

        return $fresh[$seed % $fresh->count()];
    }

    /**
     * Put a photo under a theme.
     */
    public function setTheme(string $key, ShortTheme $theme): bool
    {
        if (! in_array($key, array_column($this->all(), 'key'), true)) {
            return false;
        }

        Setting::set(self::THEMES, [...$this->themes(), $key => $theme->value]);

        return true;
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
            'library' => in_array($name, $this->removedLibraryNames(), true) ? null : $this->libraryDir().'/'.$name,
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
     * the general library photo picked by the seed, or an uploaded one when
     * the library is empty.
     */
    public function resolveKey(?string $key, ?Tilawa $tilawa, int $seed = 0): ?string
    {
        if ($this->path($key, $tilawa) !== null) {
            return $this->fullKey((string) $key);
        }

        $themes = $this->themes();
        $library = $this->libraryNames();
        $names = array_values(array_filter($library, fn (string $name) => ($themes['library:'.$name] ?? ShortTheme::General->value) === ShortTheme::General->value)) ?: $library;
        $kind = 'library';

        if ($names === []) {
            $names = $this->uploadNames();
            $kind = 'upload';
        }

        return $names === [] ? null : $kind.':'.$names[$seed % count($names)];
    }

    /**
     * Keep an uploaded photo for every short to use.
     */
    public function store(UploadedFile $file, ShortTheme $theme = ShortTheme::General): string
    {
        $name = Str::uuid()->toString().'.'.strtolower($file->extension() ?: 'jpg');

        Storage::disk(config('clips.disk'))->putFileAs(self::UPLOAD_DIR, $file, $name);
        $this->setTheme('upload:'.$name, $theme);

        return 'upload:'.$name;
    }

    /**
     * Keep a photo fetched from elsewhere, given by its contents.
     */
    public function storeContents(string $contents, ShortTheme $theme = ShortTheme::General): string
    {
        $type = getimagesizefromstring($contents)[2] ?? IMAGETYPE_JPEG;
        $name = Str::uuid()->toString().image_type_to_extension($type);

        Storage::disk(config('clips.disk'))->put(self::UPLOAD_DIR.'/'.$name, $contents);
        $this->setTheme('upload:'.$name, $theme);

        return 'upload:'.$name;
    }

    /**
     * Remove an uploaded or a library photo. Portraits stay, and so does the
     * last photo, since every short needs one to stand on.
     */
    public function remove(string $key): bool
    {
        $keys = array_column($this->all(), 'key');

        if (! in_array($key, $keys, true) || count($keys) === 1) {
            return false;
        }

        [$kind, $name] = explode(':', $key, 2);

        Setting::set(self::THEMES, array_diff_key($this->themes(), [$key => true]));

        if ($kind === 'library') {
            Setting::set(self::REMOVED_LIBRARY, [...$this->removedLibraryNames(), $name]);

            return true;
        }

        return Storage::disk(config('clips.disk'))->delete(self::UPLOAD_DIR.'/'.$name);
    }

    /**
     * The bundled photos still on offer, in a stable order.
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
            ->diff($this->removedLibraryNames())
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

    /**
     * The theme of each photo that was put under one, by its key.
     *
     * @return array<string, string>
     */
    private function themes(): array
    {
        return (array) Setting::get(self::THEMES, []);
    }

    /**
     * @return list<string>
     */
    private function removedLibraryNames(): array
    {
        return array_values((array) Setting::get(self::REMOVED_LIBRARY, []));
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
