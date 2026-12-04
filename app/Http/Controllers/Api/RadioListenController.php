<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRadioListenRequest;
use App\Models\ListenEvent;
use Illuminate\Http\JsonResponse;

class RadioListenController extends Controller
{
    /**
     * Log a heartbeat of live radio listening, clamped like recitation listening.
     */
    public function __invoke(StoreRadioListenRequest $request): JsonResponse
    {
        $seconds = min(60, (int) $request->validated('seconds'));

        if ($seconds > 0) {
            ListenEvent::create([
                'user_id' => $request->user()->id,
                'seconds' => $seconds,
                'listened_at' => now(),
            ]);
        }

        return response()->json(['ok' => true]);
    }
}
