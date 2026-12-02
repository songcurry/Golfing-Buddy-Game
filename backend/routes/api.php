<?php

use App\Enums\UserFeature;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\GameController;
use App\Http\Controllers\Api\GameOperationsController;
use App\Http\Controllers\Api\InboxController;
use App\Http\Controllers\Api\PlayerController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Middleware\RequireFeature;
use Illuminate\Support\Facades\Route;

// Loaded inside the web group: cookie session authentication + CSRF protection.
Route::get('me', [AuthController::class, 'detail']);
Route::get('games', [GameController::class, 'list']);
Route::get('games/{id}/lineup', [GameOperationsController::class, 'lineup'])->whereNumber('id');
Route::get('games/{id}', [GameController::class, 'detail'])->whereNumber('id');
Route::middleware('throttle:auth')->group(function () {
    Route::post('auth/register', [AuthController::class, 'register']);
    Route::post('auth/login', [AuthController::class, 'login']);
});
Route::middleware(['auth', 'throttle:write'])->group(function () {
    Route::post('reports', [ReportController::class, 'store']);
    Route::get('player-center', [PlayerController::class, 'detail']);
    Route::post('player-profile', [PlayerController::class, 'edit']);
    Route::get('notifications', [InboxController::class, 'list']);
    Route::get('notifications/summary', [InboxController::class, 'summary']);
    Route::post('notifications/read-all', [InboxController::class, 'readAll']);
    Route::post('notifications/{id}/read', [InboxController::class, 'read'])->whereNumber('id');
    Route::post('games/{id}/balance-teams', [GameOperationsController::class, 'balance'])->whereNumber('id');
    Route::get('games/{id}/deliveries', [GameOperationsController::class, 'deliveries'])->whereNumber('id');
    Route::post('games/{id}/deliveries/{eventId}/retry', [GameOperationsController::class, 'retry'])->whereNumber(['id', 'eventId']);
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('games', [GameController::class, 'store'])->middleware(RequireFeature::class.':'.UserFeature::GAME_PUBLISH);
    Route::post('games/{id}', [GameController::class, 'edit'])->whereNumber('id');
    Route::post('games/{id}/join', [GameController::class, 'join'])->whereNumber('id')->middleware(RequireFeature::class.':'.UserFeature::GAME_JOIN);
    Route::post('games/{id}/leave', [GameController::class, 'leave'])->whereNumber('id');
    Route::post('games/{id}/cancel', [GameController::class, 'cancel'])->whereNumber('id');
    Route::post('games/{id}/finish', [GameController::class, 'finish'])->whereNumber('id');
    Route::post('games/{id}/check-ins/{userId}', [GameController::class, 'checkIn'])->whereNumber(['id', 'userId']);
});
