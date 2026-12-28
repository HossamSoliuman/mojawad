<?php

use App\Console\Commands\AutoPostToFacebook;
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
 * Runs in its own process, not on the queue, so a long render never makes a
 * post miss its slot. Until auto posting is switched on for Facebook on the
 * Channels page it only sends what was asked to be posted at once.
 */
Schedule::command(AutoPostToFacebook::class)
    ->everyMinute()
    ->withoutOverlapping(60)
    ->runInBackground();
