<?php

use App\Enums\UserFeature;
use App\Http\Middleware\RequireFeature;
use App\Modules\Chat\Http\Controllers\Api\ChatController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:chat-read')->group(function () {
    Route::get('players', [ChatController::class, 'players']);
    Route::get('summary', [ChatController::class, 'summary']);
    Route::get('conversations', [ChatController::class, 'list']);
    Route::get('conversations/{id}', [ChatController::class, 'detail'])->whereNumber('id');
    Route::get('conversations/{id}/messages', [ChatController::class, 'messages'])->whereNumber('id');
});
Route::middleware('throttle:write')->group(function () {
    Route::post('direct', [ChatController::class, 'direct'])->middleware(RequireFeature::class.':'.UserFeature::PRIVATE_CHAT);
    Route::post('groups', [ChatController::class, 'store'])->middleware(RequireFeature::class.':'.UserFeature::GROUP_CREATE);
    Route::post('conversations/{id}/read', [ChatController::class, 'read'])->whereNumber('id');
    Route::post('conversations/{id}/members', [ChatController::class, 'invite'])->whereNumber('id');
    Route::delete('conversations/{id}/members/{userId}', [ChatController::class, 'remove'])->whereNumber(['id', 'userId']);
    Route::post('conversations/{id}/leave', [ChatController::class, 'leave'])->whereNumber('id');
    Route::post('conversations/{id}/owner', [ChatController::class, 'transfer'])->whereNumber('id');
    Route::post('conversations/{id}/name', [ChatController::class, 'edit'])->whereNumber('id');
    Route::delete('conversations/{id}', [ChatController::class, 'destroy'])->whereNumber('id');
});
Route::post('conversations/{id}/messages', [ChatController::class, 'send'])->whereNumber('id')->middleware(['throttle:chat-send', RequireFeature::class.':'.UserFeature::CHAT_SEND]);
