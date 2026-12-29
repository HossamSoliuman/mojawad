<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Output
    |--------------------------------------------------------------------------
    |
    | Rendered clips and their derived assets live on the "public" disk under
    | these directories. Like the Studio importer this is not S3-aware; revisit
    | if remote storage is ever required.
    |
    */

    'disk' => 'public',

    'output_dir' => 'clips',

    'poster_dir' => 'clips/posters',

    'overlay_dir' => 'clips/overlays',

    /*
    |--------------------------------------------------------------------------
    | Clip Length
    |--------------------------------------------------------------------------
    |
    | Presets offered in the editor (seconds) and the hard cap enforced both in
    | validation and when building the ffmpeg command.
    |
    */

    'presets' => [15, 30, 60],

    'max_duration' => 60,

    /*
    |--------------------------------------------------------------------------
    | Render
    |--------------------------------------------------------------------------
    */

    'width' => 1080,

    'height' => 1920,

    'fps' => 30,

    'render_timeout' => (int) env('CLIP_RENDER_TIMEOUT', 600),

    /*
    |--------------------------------------------------------------------------
    | Templates
    |--------------------------------------------------------------------------
    |
    | "cover-blur" uses the tilawa's cover image behind the old editor's
    | overlay. "mosque" (auto shorts) and "still" (shorts cut in the short
    | editor) share one look: a still photo that never moves, with the
    | recited words burned in as subtitles.
    |
    */

    'templates' => [
        'cover-blur',
        'mosque',
        'still',
    ],

    'default_template' => 'cover-blur',

    /*
    |--------------------------------------------------------------------------
    | Backgrounds & Fonts
    |--------------------------------------------------------------------------
    |
    | The bundled photo library, pre-cropped to 9:16. The photos are CC0
    | (Wikimedia Commons). The fonts directory is handed to libass for the
    | burned-in Arabic text.
    |
    */

    'backgrounds' => [
        'mosque' => resource_path('clips/backgrounds/mosque'),
    ],

    'fonts_dir' => resource_path('fonts'),

    /*
    |--------------------------------------------------------------------------
    | Auto Shorts
    |--------------------------------------------------------------------------
    |
    | Auto shorts send a window of the recitation to Gemini (the key from
    | config/publishing.php) for timed phrases, snap them to detected pauses,
    | align them to the Quran corpus and cut the clip on those pauses. Busy
    | models are retried; a model out of its (per-model, daily) free quota is
    | skipped and the next one in the list is used.
    |
    */

    'transcription' => [
        'models' => explode(',', (string) env('CLIP_ASR_MODELS', 'gemini-3.6-flash,gemini-3.5-flash,gemini-3-flash-preview,gemini-3.1-flash-lite,gemini-3.5-flash-lite,gemini-3.1-flash-lite-preview,gemini-flash-latest')),
        'attempts' => 3,
        'timeout' => (int) env('CLIP_ASR_TIMEOUT', 150),
        'pause_drop' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Themes
    |--------------------------------------------------------------------------
    |
    | Once the words of a short are known, Gemini reads which theme its ayat
    | belong to (App\Support\ShortTheme) and the background is taken from the
    | photos of that theme. Models are tried in turn; the light ones come
    | first to leave the daily quota of the others to the transcription.
    |
    */

    'themes' => [
        'models' => explode(',', (string) env('CLIP_THEME_MODELS', 'gemini-3.5-flash-lite,gemini-3.1-flash-lite,gemini-3-flash-preview,gemini-3.5-flash,gemini-flash-latest')),
        'timeout' => (int) env('CLIP_THEME_TIMEOUT', 40),
    ],

    'auto' => [
        'per_qari' => 10,
        'scan_window' => 150,
        'min_duration' => 25,
        'target_duration' => 55,
        'min_match_score' => 0.72,
        'max_cue_words' => 8,
    ],

    /*
    |--------------------------------------------------------------------------
    | Posting Plan
    |--------------------------------------------------------------------------
    |
    | Approved shorts are booked into these daily slots (local to `timezone`),
    | one short per slot, in the order they were approved. A slot closer than
    | `lead_minutes` is skipped so there is time to upload.
    |
    */

    'schedule' => [
        'timezone' => env('CLIPS_SCHEDULE_TIMEZONE', 'Africa/Cairo'),
        'daily' => ['13:00', '21:00'],
        'lead_minutes' => 15,
        'days_ahead' => 90,
    ],

    /*
    |--------------------------------------------------------------------------
    | Branding
    |--------------------------------------------------------------------------
    |
    | The on-video call-to-action. The string is localized through __(); the
    | UTM params are appended to the tilawa's public URL for attribution.
    |
    */

    'cta_key' => 'Listen to Mojawad on mojawad.com',

    'utm' => [
        'utm_source' => 'tiktok',
        'utm_medium' => 'clip',
        'utm_campaign' => 'short-video',
    ],

];
