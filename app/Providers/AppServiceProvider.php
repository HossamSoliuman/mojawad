<?php

namespace App\Providers;

use App\Models\FacebookPost;
use App\Models\Tilawa;
use App\Models\VideoClip;
use App\Support\LockTolerantDatabaseConnector;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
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

        // Behind Cloudflare the client's address is only in its header. The limit
        // is loose because a whole mobile network can share one address.
        RateLimiter::for('visits', fn (Request $request) => Limit::perMinute(300)
            ->by($request->header('CF-Connecting-IP') ?? $request->ip()));

        Queue::extend('database', fn () => new LockTolerantDatabaseConnector($this->app['db']));
    }
}
