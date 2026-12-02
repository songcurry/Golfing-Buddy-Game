<?php

namespace App\Modules\Region\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class RouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('region-read', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
        if (! $this->app->routesAreCached()) {
            Route::prefix('api/regions')->middleware(['web', 'throttle:region-read'])->group(__DIR__.'/../Routes/api.php');
        }
    }
}
