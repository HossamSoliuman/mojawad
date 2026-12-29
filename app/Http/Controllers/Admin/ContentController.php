<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tilawa;
use App\Models\VideoClip;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * The pages built around the content spine: one board per content type, the
 * Review inbox across all of them and the branch tree of a recitation.
 */
class ContentController extends Controller
{
    public function longVideos(): View
    {
        return $this->board('long_video', __('Long videos'));
    }

    public function shorts(): View
    {
        return $this->board('short', __('Shorts'));
    }

    public function shortBackgrounds(): View
    {
        return view('admin.make.short-backgrounds');
    }

    public function shortEditor(VideoClip $clip): View|RedirectResponse
    {
        if (! $clip->usesStillLook() || $clip->tilawa === null) {
            return redirect()->route('admin.make.shorts')->with('error', __('This short cannot be opened in the editor.'));
        }

        return view('admin.make.short-editor', ['clip' => $clip]);
    }

    public function posts(): View
    {
        return $this->board('post', __('Posts'));
    }

    public function review(): View
    {
        return $this->board(null, __('Review'), 'review');
    }

    public function recitation(Tilawa $tilawa): View
    {
        return view('admin.recitations.show', ['tilawa' => $tilawa->load('qari')]);
    }

    public function calendar(): View
    {
        return view('admin.calendar.index');
    }

    public function channels(): View
    {
        return view('admin.channels.index');
    }

    private function board(?string $type, string $title, ?string $stage = null): View
    {
        return view('admin.make.board', compact('type', 'title', 'stage'));
    }
}
