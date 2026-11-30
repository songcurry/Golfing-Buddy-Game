<?php

use App\Exceptions\ApiException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', health: '/up')
    ->withCommands([__DIR__.'/../app/Console/Crontabs'])
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('ballmate:game-reminders')->everyMinute()->withoutOverlapping(5);
        $schedule->command('ballmate:process-outbox')->everyTenSeconds()->withoutOverlapping(1);
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => '/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->render(function (ApiException $exception, Request $request) {
            return response()->json(['message' => $exception->getMessage()], $exception->status);
        });
    })->create();
