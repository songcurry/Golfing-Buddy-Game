<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\GameController;
use Illuminate\Support\Facades\Route;

// Loaded inside the web group: cookie session authentication + CSRF protection.
Route::get('me', [AuthController::class, 'detail']);
Route::get('games', [GameController::class, 'list']);
Route::get('games/{id}', [GameController::class, 'detail'])->whereNumber('id');
Route::middleware('throttle:auth')->group(function () {
    Route::post('auth/register', [AuthController::class, 'register']);
    Route::post('auth/login', [AuthController::class, 'login']);
});
Route::middleware(['auth', 'throttle:write'])->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('games', [GameController::class, 'store']);
    Route::post('games/{id}/join', [GameController::class, 'join'])->whereNumber('id');
    Route::post('games/{id}/leave', [GameController::class, 'leave'])->whereNumber('id');
    Route::post('games/{id}/cancel', [GameController::class, 'cancel'])->whereNumber('id');
    Route::post('games/{id}/finish', [GameController::class, 'finish'])->whereNumber('id');
    Route::post('games/{id}/check-ins/{userId}', [GameController::class, 'checkIn'])->whereNumber(['id', 'userId']);
});
