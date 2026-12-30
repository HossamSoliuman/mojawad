<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreVisitRequest;
use App\Services\VisitRecorder;
use Illuminate\Http\Response;

class VisitController extends Controller
{
    public function __invoke(StoreVisitRequest $request, VisitRecorder $recorder): Response
    {
        $recorder->record($request->validated(), (string) $request->userAgent(), $request->header('CF-IPCountry'));

        return response()->noContent();
    }
}
