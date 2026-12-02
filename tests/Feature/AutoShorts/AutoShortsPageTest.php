<?php

use App\Jobs\PrepareAutoShort;
use App\Jobs\RenderVideoClip;
use App\Models\VideoClip;
use Illuminate\Support\Facades\Bus;

it('plans a mosque short again when it is retried before it got subtitles', function () {
    Bus::fake();
    $clip = VideoClip::factory()->failed()->create(['template' => 'mosque', 'subtitles' => null]);

    $clip->requeue();

    Bus::assertDispatched(PrepareAutoShort::class);
    Bus::assertNotDispatched(RenderVideoClip::class);
});
