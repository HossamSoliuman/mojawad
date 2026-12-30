<?php

return [

    // Days and hours of a visit are counted in this timezone.
    'timezone' => env('VISITS_TIMEZONE', 'Africa/Cairo'),

    // Visits older than this are deleted, with their pages and events.
    'keep_days' => 400,

    // A visit counts as "on the site now" this long after its last sign of life.
    'live_minutes' => 5,

    // [good up to, poor above]. Milliseconds, except cls which has no unit.
    // The first five are Google's Core Web Vitals limits.
    'limits' => [
        'lcp_ms' => [2500, 4000],
        'inp_ms' => [200, 500],
        'cls' => [0.1, 0.25],
        'fcp_ms' => [1800, 3000],
        'ttfb_ms' => [800, 1800],
        'ready_ms' => [1000, 2500],
        'sound_ms' => [2000, 5000],
    ],

    // Listening this long means the visitor really listened.
    'engaged_seconds' => 300,

    // A share is only judged once it stands on this many samples.
    'enough_samples' => 10,

];
