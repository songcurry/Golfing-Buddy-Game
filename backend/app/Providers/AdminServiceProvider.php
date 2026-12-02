<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AdminServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('admin-login', fn (Request $request) => Limit::perMinute(8)->by($request->ip()));
        RateLimiter::for('admin-read', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('admin-write', fn (Request $request) => Limit::perMinute(45)->by($request->ip()));
    }
}
