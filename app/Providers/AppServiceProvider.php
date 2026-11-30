<?php

namespace App\Providers;

use App\Models\FacebookPost;
use App\Models\Tilawa;
use App\Models\VideoClip;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::morphMap([
            'tilawa' => Tilawa::class,
            'video_clip' => VideoClip::class,
            'facebook_post' => FacebookPost::class,
        ]);
    }
}
