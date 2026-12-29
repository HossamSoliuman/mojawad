<?php

namespace App\Livewire\Admin;

use App\Models\ShortPhoto;
use App\Services\PinterestPhotos;
use App\Services\ShortBackgrounds;
use App\Support\PhotoFlaw;
use App\Support\ShortTheme;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The photos shorts stand on: the uploaded ones, which are added here, and
 * the built-in ones. Both can be removed. The short editor picks from the same
 * photos. The browser sends photos and Pinterest links one at a time and keeps
 * each on arrival, so a bad one never holds back the rest. Each photo is kept
 * under the theme whose tab was open when it was added. The admin goes through
 * the photos and accepts or refuses each one, saying what is wrong with it.
 */
class BackgroundLibrary extends Component
{
    use WithFileUploads;

    public const MAX_MEGABYTES = 12;

    public const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** @var TemporaryUploadedFile|null */
    public $upload = null;

    /** The key of the photo waiting for its removal to be confirmed. */
    public ?string $removing = null;

    /**
     * Keep the photo that has just been uploaded. Its dimensions are read to
     * be sure it is a photo and not another file carrying a photo's name.
     *
     * @return string|null what is wrong with it, or null once it is kept
     */
    public function keep(string $theme, ShortBackgrounds $backgrounds): ?string
    {
        $problems = self::problems();

        $validator = Validator::make(
            ['upload' => $this->upload],
            ['upload' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'dimensions:min_width=1', 'max:'.self::MAX_MEGABYTES * 1024]],
            [
                'upload.required' => $problems['failed'],
                'upload.image' => $problems['type'],
                'upload.mimes' => $problems['type'],
                'upload.dimensions' => $problems['type'],
                'upload.max' => $problems['size'],
            ],
        );

        if ($validator->fails()) {
            $this->upload = null;
            $this->skipRender();

            return $validator->errors()->first('upload');
        }

        $backgrounds->store($this->upload, ShortTheme::tryFrom($theme) ?? ShortTheme::General);
        $this->upload = null;

        return null;
    }

    /**
     * Fetch the photo behind a pasted Pinterest link and keep it.
     *
     * @return string|null what is wrong with it, or null once it is kept
     */
    public function keepLink(string $link, string $theme, PinterestPhotos $pinterest, ShortBackgrounds $backgrounds): ?string
    {
        $contents = $pinterest->download($link, self::MAX_MEGABYTES * 1024 * 1024);

        if ($contents === null) {
            $this->skipRender();

            return self::problems()['link'];
        }

        $backgrounds->storeContents($contents, ShortTheme::tryFrom($theme) ?? ShortTheme::General, $link);

        return null;
    }

    public function move(string $key, string $theme, ShortBackgrounds $backgrounds): void
    {
        $theme = ShortTheme::tryFrom($theme);

        if ($theme === null || ! $backgrounds->setTheme($key, $theme)) {
            $this->dispatch('admin-toast', message: __('That is not possible at this stage.'), tone: 'error');

            return;
        }

        $this->dispatch('admin-toast', message: __('Moved to :theme.', ['theme' => $theme->label()]));
    }

    /**
     * Keep what the admin thinks of a photo; no verdict puts it back to
     * waiting.
     *
     * @param  list<string>  $flaws
     */
    public function judge(string $key, ?string $verdict, array $flaws, string $note, ShortBackgrounds $backgrounds): bool
    {
        $kept = $backgrounds->judge($key, $verdict, $flaws, $note);

        if (! $kept) {
            $this->dispatch('admin-toast', message: __('That is not possible at this stage.'), tone: 'error');
        }

        return $kept;
    }

    public function askRemove(string $key): void
    {
        $this->removing = $key;
    }

    public function cancelRemove(): void
    {
        $this->removing = null;
    }

    public function remove(ShortBackgrounds $backgrounds): void
    {
        $removed = $this->removing !== null && $backgrounds->remove($this->removing);
        $this->removing = null;

        $this->dispatch('admin-toast',
            message: $removed ? __('Photo removed.') : __('This photo cannot be removed.'),
            tone: $removed ? 'success' : 'error',
        );
    }

    /**
     * What can be wrong with a photo, worded once for the browser's own check
     * and the one here.
     *
     * @return array{type: string, size: string, failed: string, link: string, site: string}
     */
    public static function problems(): array
    {
        return [
            'type' => __('Use a JPG, PNG or WebP photo.'),
            'size' => __('Use a photo of :max MB or less.', ['max' => self::MAX_MEGABYTES]),
            'failed' => __('The photo did not upload. Try again.'),
            'link' => __('No photo was found at this link. Copy the link of a public pin.'),
            'site' => __('Paste a link from Pinterest.'),
        ];
    }

    public function render(ShortBackgrounds $backgrounds): View
    {
        $photos = collect($backgrounds->reviewed())->sortBy(fn (array $photo) => $photo['kind'] === 'upload' ? 0 : 1)->values();
        $usage = $backgrounds->usage();

        return view('livewire.admin.background-library', [
            'photos' => $photos,
            'themes' => ShortTheme::cases(),
            'counts' => $photos->countBy('theme'),
            'usage' => $usage,
            'flaws' => PhotoFlaw::cases(),
            'waiting' => $photos->filter(fn (array $photo) => $photo['photo']?->verdict === null)->count(),
            'removable' => $photos->filter(fn (array $photo) => $photo['photo']?->verdict !== ShortPhoto::REFUSED)->count() > 1,
            'unmade' => $usage[$this->removing]['unmade'] ?? 0,
        ]);
    }
}
