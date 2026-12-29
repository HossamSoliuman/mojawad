<?php

namespace App\Livewire\Admin;

use App\Services\ShortBackgrounds;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The photos shorts stand on: the uploaded ones, which are added here, and
 * the built-in ones. Both can be removed. The short editor picks from the same
 * photos. The browser sends photos one at a time and keeps each on arrival,
 * so one bad file never holds back the rest.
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
    public function keep(ShortBackgrounds $backgrounds): ?string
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

        $backgrounds->store($this->upload);
        $this->upload = null;

        return null;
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
     * @return array{type: string, size: string, failed: string}
     */
    public static function problems(): array
    {
        return [
            'type' => __('Use a JPG, PNG or WebP photo.'),
            'size' => __('Use a photo of :max MB or less.', ['max' => self::MAX_MEGABYTES]),
            'failed' => __('The photo did not upload. Try again.'),
        ];
    }

    public function render(ShortBackgrounds $backgrounds): View
    {
        $photos = collect($backgrounds->all());
        $usage = $backgrounds->usage();

        return view('livewire.admin.background-library', [
            'uploads' => $photos->where('kind', 'upload')->values(),
            'library' => $photos->where('kind', 'library')->values(),
            'usage' => $usage,
            'removable' => $photos->count() > 1,
            'unmade' => $usage[$this->removing]['unmade'] ?? 0,
        ]);
    }
}
