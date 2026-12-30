<?php

use App\Console\Commands\AutoPostContent;
use App\Console\Commands\CleanTmpUploads;
use App\Console\Commands\MakeDailyContent;
use App\Models\Visit;
use App\Services\ContentSpine;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(CleanTmpUploads::class)->hourly();

Schedule::command('model:prune', ['--model' => [Visit::class]])->dailyAt('03:30');

Schedule::call(fn () => app(ContentSpine::class)->settleDue())
    ->name('content:settle-due')
    ->everyFiveMinutes();

Schedule::command(MakeDailyContent::class)
    ->dailyAt(config('publishing.daily.time'))
    ->timezone(config('publishing.daily.timezone'))
    ->when(fn (): bool => config('publishing.daily.enabled'));

/*
 * Runs in its own process, not on the queue, so a long render never makes a
 * post miss its slot. Until auto posting is switched on for a channel on the
 * Channels page it only sends what was asked to be posted at once.
 */
Schedule::command(AutoPostContent::class)
    ->everyMinute()
    ->withoutOverlapping(60)
    ->runInBackground();
