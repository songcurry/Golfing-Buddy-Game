<?php

namespace App\Modules\Community\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class RouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // This project uses Laravel's native provider registration and session authentication.
        if (! $this->app->routesAreCached()) {
            Route::prefix('api/community')->middleware('web')->group(__DIR__.'/../Routes/api.php');
        }
    }
}
