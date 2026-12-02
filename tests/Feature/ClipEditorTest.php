<?php

use App\Jobs\RenderVideoClip;
use App\Models\Qari;
use App\Models\Tilawa;
use App\Models\VideoClip;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['admin', 'creator', 'reviewer', 'user'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }
    Storage::fake('public');
});

it('renders a clip end to end when ffmpeg succeeds', function () {
    Process::fake(function ($process) {
        $cmd = (array) $process->command;
        $output = end($cmd);
        if (is_string($output) && $output !== '') {
            @file_put_contents($output, 'binary');
        }

        return Process::result(output: '', errorOutput: '', exitCode: 0);
    });

    $tilawa = Tilawa::factory()->approved()->create();
    Storage::disk('public')->put($tilawa->audio_path, 'audio-bytes');

    $clip = VideoClip::factory()->create([
        'tilawa_id' => $tilawa->id,
        'template' => 'cover-blur',
        'clip_duration' => 30,
        'status' => 'pending',
    ]);
    Storage::disk('public')->put($clip->overlay_path, 'png-bytes');

    (new RenderVideoClip($clip->id))->handle();

    $clip->refresh();
    expect($clip->status)->toBe('completed')
        ->and($clip->output_path)->not->toBeNull()
        ->and($clip->poster_path)->not->toBeNull()
        ->and($clip->duration)->toBe(30);

    Storage::disk('public')->assertExists($clip->output_path);
    Process::assertRanTimes(fn () => true, 2);

    Process::assertNotRan(function ($process) {
        $cmd = implode(' ', array_map('strval', (array) $process->command));

        return str_contains($cmd, 'showwaves');
    });
});

it('renders the sharp cover from the qari image when the tilawa has no own cover', function () {
    Process::fake(function ($process) {
        $cmd = (array) $process->command;
        $output = end($cmd);
        if (is_string($output) && $output !== '') {
            @file_put_contents($output, 'binary');
        }

        return Process::result(output: '', errorOutput: '', exitCode: 0);
    });

    $qari = Qari::factory()->create(['image' => 'qari-images/reciter.jpg']);
    Storage::disk('public')->put($qari->image, 'cover-bytes');
    $tilawa = Tilawa::factory()->approved()->create(['qari_id' => $qari->id, 'cover_image' => null]);
    Storage::disk('public')->put($tilawa->audio_path, 'audio-bytes');

    $clip = VideoClip::factory()->create([
        'tilawa_id' => $tilawa->id,
        'template' => 'cover-blur',
        'clip_duration' => 30,
        'status' => 'pending',
    ]);
    Storage::disk('public')->put($clip->overlay_path, 'png-bytes');

    (new RenderVideoClip($clip->id))->handle();

    expect($clip->fresh()->status)->toBe('completed');

    Process::assertRan(function ($process) {
        $cmd = implode(' ', array_map('strval', (array) $process->command));

        return str_contains($cmd, 'force_original_aspect_ratio=increase')
            && ! str_contains($cmd, 'boxblur')
            && ! str_contains($cmd, 'showwaves');
    });
});

it('marks the clip failed when the source audio is missing', function () {
    $tilawa = Tilawa::factory()->approved()->create();
    $clip = VideoClip::factory()->create(['tilawa_id' => $tilawa->id, 'status' => 'pending']);

    $job = new RenderVideoClip($clip->id);

    try {
        $job->handle();
    } catch (Throwable $e) {
        $job->failed($e);
    }

    $clip->refresh();
    expect($clip->status)->toBe('failed')
        ->and($clip->error)->toContain('Source audio not found');
});
