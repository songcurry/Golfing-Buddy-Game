<?php

namespace App\Modules\Chat\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class RouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('chat-read', fn (Request $request) => Limit::perMinute(180)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('chat-send', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->id ?: $request->ip()));
        if (! $this->app->routesAreCached()) {
            Route::prefix('api/chat')->middleware(['web', 'auth'])->group(__DIR__.'/../Routes/api.php');
        }
    }
}
