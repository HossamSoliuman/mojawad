<?php

use App\Console\Commands\CleanTmpUploads;
use App\Console\Commands\MakeDailyContent;
use App\Services\ContentSpine;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(CleanTmpUploads::class)->hourly();

Schedule::call(fn () => app(ContentSpine::class)->settleDue())
    ->name('content:settle-due')
    ->everyFiveMinutes();

Schedule::command(MakeDailyContent::class)
    ->dailyAt(config('publishing.daily.time'))
    ->timezone(config('publishing.daily.timezone'))
    ->when(fn (): bool => config('publishing.daily.enabled'));

/*
 * Facebook publishing is no longer scheduled: posts go out by hand from the
 * publishing workspace. The `facebook:publish-due` command is still there to
 * be run manually if the automatic queue is ever brought back.
 */
