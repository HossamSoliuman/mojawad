<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AutoShortStoreRequest;
use App\Http\Requests\ClipStoreRequest;
use App\Http\Requests\ClipTiktokRequest;
use App\Jobs\PrepareAutoShort;
use App\Jobs\RenderVideoClip;
use App\Models\Qari;
use App\Models\Tilawa;
use App\Models\VideoClip;
use App\Services\AutoShortQueue;
use App\Services\ContentActions;
use App\Services\ContentSpine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClipController extends Controller
{
    public function index(Request $request): View
    {
        $preselect = $request->integer('tilawa') > 0
            ? Tilawa::query()->with('qari')->find($request->integer('tilawa'))
            : null;

        return view('admin.clips.index', [
            'preselect' => $preselect ? $this->pickerPayload($preselect) : null,
            'templates' => config('clips.templates'),
            'presets' => config('clips.presets'),
            'maxDuration' => config('clips.max_duration'),
            'autoQaris' => Qari::whereHas('tilawat', fn ($query) => $query->where('status', 'active'))
                ->ordered()
                ->get(['id', 'name_ar', 'name_en']),
            'autoCount' => (int) config('clips.auto.per_qari'),
        ]);
    }

    /**
     * Searchable tilawa picker for the editor — returns the fields the preview
     * and scrubber need (audio + duration), which the public search omits. With
     * a short/empty query it returns the most recent tilawat so the picker can
     * surface suggestions the moment it is focused.
     */
    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->get('q', ''));

        $tilawat = Tilawa::with('qari')
            ->where('status', 'active')
            ->when(mb_strlen($q) >= 2, function ($query) use ($q) {
                $query->where(function ($query) use ($q) {
                    $query->where('title_ar', 'like', '%'.$q.'%')
                        ->orWhere('title_en', 'like', '%'.$q.'%')
                        ->orWhereHas('qari', function ($sub) use ($q) {
                            $sub->where('name_ar', 'like', '%'.$q.'%')
                                ->orWhere('name_en', 'like', '%'.$q.'%');
                        });
                });
            })
            ->latest()
            ->take(12)
            ->get()
            ->map(fn (Tilawa $t) => $this->pickerPayload($t));

        return response()->json(['tilawat' => $tilawat]);
    }

    public function store(ClipStoreRequest $request): RedirectResponse
    {
        $overlayPath = $this->storeOverlay($request->input('overlay'));

        $clip = VideoClip::create([
            'tilawa_id' => (int) $request->input('tilawa_id'),
            'created_by' => Auth::id(),
            'template' => (string) $request->input('template'),
            'clip_start' => (int) $request->input('clip_start'),
            'clip_duration' => (int) $request->input('clip_duration'),
            'caption_ar' => $request->input('caption_ar'),
            'overlay_path' => $overlayPath,
            'status' => 'pending',
        ]);

        RenderVideoClip::dispatch($clip->id);

        return redirect()->route('admin.clips.index')
            ->with('success', __('Clip queued for rendering.'));
    }

    /**
     * Queue mosque shorts with Quran subtitles for a qari; each is planned
     * from the recitation audio and rendered in the background.
     */
    public function auto(AutoShortStoreRequest $request, AutoShortQueue $queue): RedirectResponse
    {
        $clips = $queue->queueForQari(Qari::findOrFail($request->integer('qari_id')), $request->integer('count'), $request->user());

        if ($clips->isEmpty()) {
            return redirect()->route('admin.clips.index')->with('error', __('This qari has no recitations left for new shorts.'));
        }

        return redirect()->route('admin.clips.index')->with('success', trans_choice(':count short queued.|:count shorts queued.', $clips->count(), ['count' => $clips->count()]));
    }

    public function retry(VideoClip $clip): RedirectResponse
    {
        $clip->update(['status' => 'pending', 'error' => null]);

        if ($clip->template === 'mosque' && empty($clip->subtitles)) {
            PrepareAutoShort::dispatch($clip->id);

            return redirect()->route('admin.clips.index')->with('success', __('Render re-queued.'));
        }

        RenderVideoClip::dispatch($clip->id);

        return redirect()->route('admin.clips.index')->with('success', __('Render re-queued.'));
    }

    public function tiktok(ClipTiktokRequest $request, VideoClip $clip, ContentSpine $spine, ContentActions $actions): RedirectResponse
    {
        $url = $request->input('tiktok_url');
        $clip->update(['tiktok_url' => $url]);

        $item = $spine->syncClip($clip);
        $item->forceFill(['approved_at' => $item->approved_at ?? now()])->save();

        $actions->markPosted($item, 'tiktok', $url, null, $request->user()->id);

        return redirect()->route('admin.clips.index')->with('success', __('TikTok link saved.'));
    }

    public function destroy(VideoClip $clip): RedirectResponse
    {
        $clip->deleteFiles();
        $clip->delete();

        return redirect()->route('admin.clips.index')->with('success', __('Clip removed.'));
    }

    public function download(VideoClip $clip): StreamedResponse
    {
        abort_unless($clip->output_path && Storage::disk(config('clips.disk'))->exists($clip->output_path), 404);

        $name = Str::slug(optional($clip->tilawa)->title ?: 'mojawad-clip').'-'.$clip->id.'.mp4';

        return Storage::disk(config('clips.disk'))->download($clip->output_path, $name);
    }

    /**
     * What the editor's recitation picker needs about a recitation.
     *
     * @return array{id: int, title: string, qari: string, surah: ?string, cover: string, audio: string, duration: int}
     */
    private function pickerPayload(Tilawa $tilawa): array
    {
        return [
            'id' => $tilawa->id,
            'title' => $tilawa->title,
            'qari' => $tilawa->qari->name,
            'surah' => $tilawa->surah_name,
            'cover' => $tilawa->cover_url,
            'audio' => $tilawa->audio_url,
            'duration' => (int) $tilawa->duration,
        ];
    }

    private function storeOverlay(string $dataUrl): string
    {
        $data = base64_decode((string) preg_replace('#^data:image/png;base64,#', '', $dataUrl), true);

        $disk = Storage::disk(config('clips.disk'));
        $path = config('clips.overlay_dir').'/'.Str::uuid()->toString().'.png';

        $disk->put($path, $data);

        return $path;
    }
}
