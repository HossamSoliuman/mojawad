<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\VideoClip;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClipController extends Controller
{
    public function download(VideoClip $clip): StreamedResponse
    {
        abort_unless($clip->output_path && Storage::disk(config('clips.disk'))->exists($clip->output_path), 404);

        $name = Str::slug(optional($clip->tilawa)->title ?: 'mojawad-clip').'-'.$clip->id.'.mp4';

        return Storage::disk(config('clips.disk'))->download($clip->output_path, $name);
    }
}
