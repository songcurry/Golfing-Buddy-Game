<?php

use App\Enums\UserFeature;
use App\Http\Middleware\RequireFeature;
use App\Modules\Community\Http\Controllers\Api\PostController;
use Illuminate\Support\Facades\Route;

Route::get('posts', [PostController::class, 'list']);
Route::get('posts/{id}', [PostController::class, 'detail'])->whereNumber('id');
Route::get('posts/{id}/comments', [PostController::class, 'comments'])->whereNumber('id');
Route::get('posts/{id}/images/{index}', [PostController::class, 'image'])->whereNumber(['id', 'index']);
Route::middleware(['auth', 'throttle:write'])->group(function () {
    Route::post('posts', [PostController::class, 'store'])->middleware(RequireFeature::class.':'.UserFeature::POST_PUBLISH);
    Route::delete('posts/{id}', [PostController::class, 'destroy'])->whereNumber('id');
    Route::post('posts/{id}/comments', [PostController::class, 'comment'])->whereNumber('id')->middleware(RequireFeature::class.':'.UserFeature::COMMENT);
    Route::delete('posts/{id}/comments/{commentId}', [PostController::class, 'destroyComment'])->whereNumber(['id', 'commentId']);
    Route::post('posts/{id}/likes', [PostController::class, 'like'])->whereNumber('id')->middleware(RequireFeature::class.':'.UserFeature::REACT);
    Route::post('posts/{id}/favorites', [PostController::class, 'favorite'])->whereNumber('id')->middleware(RequireFeature::class.':'.UserFeature::REACT);
});
