<?php

namespace App\Livewire\Admin;

use App\Jobs\PrepareShortSubtitles;
use App\Models\ContentItem;
use App\Models\VideoClip;
use App\Services\ShortAudio;
use App\Services\ShortBackgrounds;
use App\Services\ShortDrafts;
use App\Services\ShortSubtitles;
use App\Support\ShortEdit;
use App\Support\ShortLook;
use App\Support\ShortTheme;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Async;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The short editor: cut the audio of a short from its recitation, frame it
 * on a still photo, set its lines of text and time its words. The timeline
 * and the preview run in the browser; this component keeps the draft saved,
 * makes the gapless preview audio, times the words and sends the short to
 * be rendered.
 */
class ShortEditor extends Component
{
    use WithFileUploads;

    /** The shortest short worth posting, in seconds. */
    public const MIN_LENGTH = 3;

    /** The most words a short can carry. */
    private const MAX_WORDS = 600;

    #[Locked]
    public int $clipId;

    /** @var TemporaryUploadedFile|null */
    #[Validate('nullable|image|mimes:jpg,jpeg,png,webp|max:12288')]
    public $upload = null;

    public function mount(VideoClip $clip): void
    {
        abort_unless($clip->usesStillLook() && $clip->tilawa !== null, 404);

        $this->clipId = $clip->id;
    }

    /**
     * Keep the draft: the cut, the look and (unless they are being timed
     * right now) the words.
     *
     * @param  array<string, mixed>  $state
     * @return array{saved: bool, length: float}
     */
    #[Renderless]
    public function save(array $state): array
    {
        $clip = $this->clip();
        $this->store($clip, $state);

        return ['saved' => true, 'length' => ShortEdit::forClip($clip)->length()];
    }

    /**
     * The URL of the cut as it sounds in the short, for gapless playback. It
     * takes seconds to make, so saving does not wait for it.
     *
     * @param  array<string, mixed>  $cut
     */
    #[Renderless]
    public function previewAudio(array $cut, ShortAudio $audio): ?string
    {
        $clip = $this->clip();
        $edit = $this->editFrom($clip, $cut);

        if ($edit->length() <= 0) {
            return null;
    #[Async]
        }

        return $audio->preview($clip->tilawa, $edit);
    }

    /**
     * Save, then time the words of the short in the background.
     *
     * @param  array<string, mixed>  $state
     * @return array{state: string}
     */
    #[Renderless]
    public function generateSubtitles(array $state): array
    {
        $clip = $this->clip();
        $this->store($clip, $state);

        if ($this->tooLong($clip)) {
            $this->toast(__('Cut the short to :max seconds or less first.', ['max' => (int) config('clips.max_duration')]), 'error');

            return ['state' => (string) ($clip->subtitles['state'] ?? 'none')];
        }

        $clip->update(['subtitles' => array_merge((array) $clip->subtitles, ['state' => 'working', 'error' => null])]);

        PrepareShortSubtitles::dispatch($clip->id);

        return ['state' => 'working'];
    }

    /**
     * The words as they are now, moved onto the reciter's pauses in the cut.
     * Nothing is saved; the editor takes the result as an undoable change.
     *
     * @param  array<string, mixed>  $state
     * @return array{words: list<array{text: string, start: float, end: float, ayah: int, br: bool}>, moved: int}
     */
    #[Renderless]
    public function fitWords(array $state, ShortSubtitles $subtitles): array
    {
        $clip = $this->clip();
        $words = $this->cleanWords((array) ($state['words'] ?? []));
        $edit = $this->editFrom($clip, (array) ($state['edit'] ?? []));

        if ($words === [] || $edit->length() <= 0) {
            return ['words' => $words, 'moved' => 0];
        }

        $fitted = $subtitles->retime($clip->tilawa, $words, $edit->in, $edit->out);
        $moved = count(array_filter($words, fn (array $word, int $index) => abs($word['start'] - $fitted[$index]['start']) >= 0.01, ARRAY_FILTER_USE_BOTH));

        return ['words' => $fitted, 'moved' => $moved];
    }

    /**
     * Where the timing of the words stands, with the words once ready, their
     * theme and the background chosen for it.
     *
     * @return array{state: string, error: ?string, words: list<array<string, mixed>>|null, covered: array<int, float>|null, theme: ?string, background: ?string}
     */
    #[Renderless]
    public function subtitleState(): array
    {
        $subtitles = (array) $this->clip()->subtitles;

        return [
            'state' => (string) ($subtitles['state'] ?? (isset($subtitles['words']) ? 'ready' : 'none')),
            'error' => $subtitles['error'] ?? null,
            'words' => $subtitles['words'] ?? null,
            'covered' => $subtitles['covered'] ?? null,
            'theme' => $subtitles['theme'] ?? null,
            'background' => $subtitles['background'] ?? null,
        ];
    }

    /**
     * Save and send the short to be made. Words are timed first when they
     * do not cover the cut. Then the next draft opens, or the Make tab.
     *
     * @param  array<string, mixed>  $state
     */
    public function make(array $state, ShortDrafts $drafts): void
    {
        $clip = $this->clip();

        if (! $clip->isEditable()) {
            $this->toast(__('That is not possible at this stage.'), 'error');
            $this->skipRender();

            return;
        }

        $this->store($clip, $state);
        $length = ShortEdit::forClip($clip)->length();

        if ($length < self::MIN_LENGTH || $this->tooLong($clip)) {
            $this->toast(__('A short runs between :min and :max seconds.', ['min' => self::MIN_LENGTH, 'max' => (int) config('clips.max_duration')]), 'error');
            $this->skipRender();

            return;
        }

        if (($clip->subtitles['state'] ?? null) === 'working') {
            $this->toast(__('Wait until the words are timed.'), 'error');
            $this->skipRender();

            return;
        }

        ContentItem::query()
            ->where('subject_type', $clip->getMorphClass())
            ->where('subject_id', $clip->id)
            ->update(['approved_at' => null]);

        $clip->update(['template' => 'still']);
        $clip->requeue();

        $next = $drafts->after($clip->id);

        session()->flash('success', __('Short sent to be made. It appears in Review when it is ready.'));

        $this->redirectRoute($next !== null ? 'admin.make.shorts.edit' : 'admin.make.shorts', $next !== null ? ['clip' => $next] : ['stage' => 'make']);
    }

    /**
     * Delete a draft that is not wanted after all.
     */
    public function discard(ShortDrafts $drafts): void
    {
        $clip = $this->clip();

        if (! $clip->isDraft()) {
            $this->toast(__('That is not possible at this stage.'), 'error');
            $this->skipRender();

            return;
        }

        $clip->deleteFiles();
        $clip->delete();

        $next = $drafts->after($clip->id);

        session()->flash('success', __('Draft deleted.'));

        $this->redirectRoute($next !== null ? 'admin.make.shorts.edit' : 'admin.make.shorts', $next !== null ? ['clip' => $next] : ['stage' => 'pick']);
    }

    /**
     * Keep an uploaded photo in the library, under the theme of this short,
     * and pick it.
     */
    public function updatedUpload(): void
    {
        $backgrounds = app(ShortBackgrounds::class);

        try {
            $this->validateOnly('upload');
        } catch (ValidationException $exception) {
            $this->upload = null;
            $this->toast($exception->validator->errors()->first('upload'), 'error');
            $this->skipRender();

            return;
        }

        $clip = $this->clip();
        $key = $backgrounds->store($this->upload, ShortTheme::tryFrom((string) ($clip->subtitles['theme'] ?? '')) ?? ShortTheme::General);
        $this->upload = null;

        $item = collect($backgrounds->all($clip->tilawa))->firstWhere('key', $key);

        $this->dispatch('short-background-added', item: $item);
        $this->skipRender();
    }

    #[Renderless]
    public function removeBackground(string $key, ShortBackgrounds $backgrounds): bool
    {
        $removed = $backgrounds->remove($key);

        $this->toast($removed ? __('Photo removed.') : __('That is not possible at this stage.'), $removed ? 'success' : 'error');

        return $removed;
    }

    public function render(): View
    {
        $backgrounds = app(ShortBackgrounds::class);
        $drafts = app(ShortDrafts::class);
        $clip = $this->clip();
        $tilawa = $clip->tilawa;
        $edit = ShortEdit::forClip($clip);
        $surah = (int) ($clip->subtitles['surah'] ?? $tilawa->surah_number) ?: null;
        $look = ShortLook::from(is_array($clip->edit) ? $clip->edit : [], $tilawa, $surah);
        $look['background'] = $backgrounds->resolveKey($look['background'] ?? $clip->background_path, $tilawa, $clip->id);
        $draftIds = $drafts->ids();
        $position = $draftIds->search($clip->id);

        return view('livewire.admin.short-editor', [
            'clip' => $clip,
            'tilawa' => $tilawa,
            'draftPosition' => $position === false ? null : $position + 1,
            'draftCount' => $draftIds->count(),
            'previousDraft' => $position === false ? null : $draftIds->get($position - 1),
            'nextDraft' => $position === false ? null : $draftIds->get($position + 1),
            'config' => [
                'tilawa' => [
                    'id' => $tilawa->id,
                    'audio' => $tilawa->audio_src,
                    'duration' => (float) $tilawa->duration,
                    'peaks' => route('admin.make.shorts.peaks', $tilawa),
                ],
                'edit' => $edit->toArray(),
                'look' => $look,
                'words' => $clip->subtitles['words'] ?? [],
                'subtitles' => $this->subtitleState(),
                'backgrounds' => $backgrounds->all($tilawa),
                'themes' => ShortTheme::options(),
                'qariPhoto' => $tilawa->qari?->image_url,
                'minLength' => self::MIN_LENGTH,
                'maxLength' => (int) config('clips.max_duration'),
                'firstCut' => ShortDrafts::FIRST_CUT,
                'frame' => ['width' => (int) config('clips.width'), 'height' => (int) config('clips.height')],
                'ayahSize' => ShortLook::AYAH_SIZE,
                'emRatio' => ShortLook::EM_RATIO,
                'colors' => ShortLook::COLORS,
                'editable' => $clip->isEditable(),
            ],
        ]);
    }

    private function clip(): VideoClip
    {
        return VideoClip::query()->with('tilawa.qari')->findOrFail($this->clipId);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function store(VideoClip $clip, array $state): void
    {
        $edit = $this->editFrom($clip, (array) ($state['edit'] ?? []));
        $look = ShortLook::from((array) ($state['look'] ?? []), $clip->tilawa);
        $backgrounds = app(ShortBackgrounds::class);

        if ($backgrounds->path($look['background'], $clip->tilawa) === null) {
            $look['background'] = $backgrounds->resolveKey($clip->edit['background'] ?? $clip->background_path, $clip->tilawa, $clip->id);
        }

        $attributes = [
            'edit' => array_merge($look, $edit->toArray()),
            'background_path' => $look['background'],
        ];

        if (! in_array($clip->status, ['completed', 'processing', 'pending'], true)) {
            $attributes['clip_start'] = $edit->in;
            $attributes['clip_duration'] = (int) round($edit->length());
        }

        $subtitles = (array) $clip->subtitles;

        if (isset($state['words']) && is_array($state['words']) && ($subtitles['state'] ?? null) !== 'working') {
            $attributes['subtitles'] = array_merge($subtitles, ['words' => $this->cleanWords($state['words'])]);
        }

        $clip->update($attributes);
    }

    /**
     * @param  array<string, mixed>  $cut
     */
    private function editFrom(VideoClip $clip, array $cut): ShortEdit
    {
        return ShortEdit::make(
            (float) ($cut['in'] ?? 0),
            (float) ($cut['out'] ?? 0),
            array_slice((array) ($cut['cuts'] ?? []), 0, 300),
            (float) $clip->tilawa->duration,
        );
    }

    /**
     * @param  array<int, mixed>  $words
     * @return list<array{text: string, start: float, end: float, ayah: int, br: bool}>
     */
    private function cleanWords(array $words): array
    {
        $clean = [];

        foreach (array_slice($words, 0, self::MAX_WORDS) as $word) {
            if (! is_array($word) || ! is_numeric($word['start'] ?? null) || ! is_numeric($word['end'] ?? null)) {
                continue;
            }

            $text = mb_substr(trim((string) ($word['text'] ?? '')), 0, 80);
            $start = round(max(0, (float) $word['start']), 3);

            if ($text === '') {
                continue;
            }

            $clean[] = [
                'text' => $text,
                'start' => $start,
                'end' => round(max($start + 0.05, (float) $word['end']), 3),
                'ayah' => (int) ($word['ayah'] ?? 0),
                'br' => (bool) ($word['br'] ?? false),
            ];
        }

        usort($clean, fn (array $a, array $b) => $a['start'] <=> $b['start']);

        return $clean;
    }

    private function tooLong(VideoClip $clip): bool
    {
        return ShortEdit::forClip($clip)->length() > (float) config('clips.max_duration') + 0.01;
    }

    private function toast(string $message, string $tone = 'success'): void
    {
        $this->dispatch('admin-toast', message: $message, tone: $tone);
    }
}
