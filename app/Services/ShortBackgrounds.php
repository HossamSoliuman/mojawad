<?php

namespace App\Services;

use App\Models\ShortPhoto;
use App\Models\Tilawa;
use App\Models\VideoClip;
use App\Support\PhotoFlaw;
use App\Support\ShortTheme;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The still photos a short can stand on: the bundled mosque photos, photos
 * uploaded in the editor and the qari's own portrait. A background is stored
 * on the clip as a key: "library:<file>", "upload:<file>" or "qari". A bare
 * file name (older auto shorts) means a library photo. Every photo belongs to
 * one theme, so a short can stand on one that suits its ayat. The admin accepts
 * or refuses each photo; a refused one is kept but no short stands on it.
 */
class ShortBackgrounds
{
    public const UPLOAD_DIR = 'clips/backgrounds';

    public const QARI = 'qari';

    /**
     * Every background on offer for a recitation, library first, then the
     * uploads (newest first) and the qari portrait.
     *
     * @return list<array{key: string, url: string, kind: string, name: string, theme: ?string}>
     */
    public function all(?Tilawa $tilawa = null): array
    {
        $records = $this->records();
        $items = array_values(array_filter(
            $this->stored($records),
            fn (array $item) => $records->get($item['key'])?->verdict !== ShortPhoto::REFUSED,
        ));

        if ($tilawa?->qari?->image && is_file($this->qariPath($tilawa))) {
            $items[] = ['key' => self::QARI, 'url' => $tilawa->qari->image_url, 'kind' => 'qari', 'name' => (string) $tilawa->qari->name, 'theme' => null];
        }

        return $items;
    }

    /**
     * Every photo in the library with what the admin thinks of it, the
     * refused ones included.
     *
     * @return list<array{key: string, url: string, kind: string, name: string, theme: string, photo: ?ShortPhoto}>
     */
    public function reviewed(): array
    {
        $records = $this->records();

        return array_map(fn (array $item) => [...$item, 'photo' => $records->get($item['key'])], $this->stored($records));
    }

    /**
     * Keep what the admin thinks of a photo, or put it back to waiting when
     * the verdict is null. The last photo on offer cannot be refused, since
     * every short needs one to stand on.
     *
     * @param  list<string>  $flaws
     */
    public function judge(string $key, ?string $verdict, array $flaws = [], ?string $note = null): bool
    {
        if (! $this->holds($key) || ($verdict === ShortPhoto::REFUSED && $this->isLast($key))) {
            return false;
        }

        $refused = $verdict === ShortPhoto::REFUSED;
        $known = array_column(PhotoFlaw::cases(), 'value');

        ShortPhoto::query()->updateOrCreate(['key' => $key], [
            'verdict' => in_array($verdict, [ShortPhoto::ACCEPTED, ShortPhoto::REFUSED], true) ? $verdict : null,
            'flaws' => $refused ? array_values(array_intersect($known, $flaws)) : null,
            'note' => $refused ? (Str::limit(trim((string) $note), 500, '') ?: null) : null,
        ]);

        return true;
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
        if (! $this->holds($key)) {
            return false;
        }

        ShortPhoto::query()->updateOrCreate(['key' => $key], ['theme' => $theme]);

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
     * The photo file behind a key, or null when it is gone or was refused.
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
        $record = ShortPhoto::query()->firstWhere('key', $kind.':'.$name);

        if ($record?->removed_at !== null || $record?->verdict === ShortPhoto::REFUSED) {
            return null;
        }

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
     * the general photo picked by the seed, or any photo when no general one
     * is left.
     */
    public function resolveKey(?string $key, ?Tilawa $tilawa, int $seed = 0): ?string
    {
        if ($this->path($key, $tilawa) !== null) {
            return $this->fullKey((string) $key);
        }

        $photos = collect($this->all());
        $general = $photos->where('theme', ShortTheme::General->value);
        $keys = ($general->isEmpty() ? $photos : $general)->pluck('key');

        return $keys->isEmpty() ? null : $keys[$seed % $keys->count()];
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
     * Keep a photo fetched from elsewhere, given by its contents and the link
     * it came from.
     */
    public function storeContents(string $contents, ShortTheme $theme = ShortTheme::General, ?string $source = null): string
    {
        $type = getimagesizefromstring($contents)[2] ?? IMAGETYPE_JPEG;
        $name = Str::uuid()->toString().image_type_to_extension($type);

        Storage::disk(config('clips.disk'))->put(self::UPLOAD_DIR.'/'.$name, $contents);
        ShortPhoto::query()->create(['key' => 'upload:'.$name, 'theme' => $theme, 'source' => $source === null ? null : Str::limit($source, 500, '')]);

        return 'upload:'.$name;
    }

    /**
     * Remove an uploaded or a library photo. The file of a library photo
     * belongs to the code, so it stays on disk and is only left out. Portraits
     * stay, and so does the last photo, since every short needs one to stand on.
     */
    public function remove(string $key): bool
    {
        if (! $this->holds($key) || $this->isLast($key)) {
            return false;
        }

        ShortPhoto::query()->updateOrCreate(['key' => $key], ['removed_at' => now()]);

        [$kind, $name] = explode(':', $key, 2);

        return $kind === 'library' || Storage::disk(config('clips.disk'))->delete(self::UPLOAD_DIR.'/'.$name);
    }

    /**
     * The bundled photos still on offer, in a stable order.
     *
     * @return list<string>
     */
    public function libraryNames(): array
    {
        $records = $this->records();

        return array_values(array_filter(
            $this->libraryFiles($records),
            fn (string $name) => $records->get('library:'.$name)?->verdict !== ShortPhoto::REFUSED,
        ));
    }

    public function libraryPath(string $name): ?string
    {
        $path = $this->libraryDir().'/'.basename($name);

        return is_file($path) ? $path : null;
    }

    /**
     * The photos kept on disk, library first, then the uploads (newest first).
     *
     * @param  Collection<string, ShortPhoto>  $records
     * @return list<array{key: string, url: string, kind: string, name: string, theme: string}>
     */
    private function stored(Collection $records): array
    {
        $item = fn (string $kind, string $name, string $url) => [
            'key' => $kind.':'.$name,
            'url' => $url,
            'kind' => $kind,
            'name' => $name,
            'theme' => ($records->get($kind.':'.$name)?->theme ?? ShortTheme::General)->value,
        ];

        return [
            ...array_map(fn (string $name) => $item('library', $name, $this->libraryUrl($name)), $this->libraryFiles($records)),
            ...array_map(fn (string $name) => $item('upload', $name, Storage::disk(config('clips.disk'))->url(self::UPLOAD_DIR.'/'.$name)), $this->uploadNames()),
        ];
    }

    /**
     * @param  Collection<string, ShortPhoto>  $records
     * @return list<string>
     */
    private function libraryFiles(Collection $records): array
    {
        $directory = $this->libraryDir();

        if (! is_dir($directory)) {
            return [];
        }

        return collect(File::files($directory))
            ->filter(fn ($file) => in_array(strtolower($file->getExtension()), ['jpg', 'jpeg', 'png', 'webp'], true))
            ->map(fn ($file) => $file->getFilename())
            ->reject(fn (string $name) => $records->get('library:'.$name)?->removed_at !== null)
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Older auto shorts hold a bare file name, which means a library photo.
     */
    private function fullKey(string $key): string
    {
        return str_contains($key, ':') || $key === self::QARI ? $key : 'library:'.basename($key);
    }

    /**
     * What is known about each photo, by its key.
     *
     * @return Collection<string, ShortPhoto>
     */
    private function records(): Collection
    {
        return ShortPhoto::query()->get()->keyBy('key');
    }

    private function holds(string $key): bool
    {
        return in_array($key, array_column($this->stored($this->records()), 'key'), true);
    }

    /**
     * Whether this is the only photo the shorts can still stand on.
     */
    private function isLast(string $key): bool
    {
        return array_column($this->all(), 'key') === [$key];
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
