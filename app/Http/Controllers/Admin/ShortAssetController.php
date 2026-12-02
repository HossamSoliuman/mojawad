<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tilawa;
use App\Services\AudioPeaks;
use App\Services\ShortBackgrounds;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Files the short editor reads: the bundled background photos (kept outside
 * the public folder) and the waveform envelope of a recitation.
 */
class ShortAssetController extends Controller
{
    public function background(string $name, ShortBackgrounds $backgrounds): BinaryFileResponse
    {
        $path = $backgrounds->libraryPath($name);

        abort_if($path === null, 404);

        return response()->file($path, ['Cache-Control' => 'private, max-age=604800']);
    }

    /**
     * The envelope is made the first time a recitation is opened, which takes
     * a few seconds for a long one.
     */
    public function peaks(Tilawa $tilawa, AudioPeaks $peaks): BinaryFileResponse
    {
        set_time_limit(600);

        return response()->file($peaks->path($tilawa), [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
