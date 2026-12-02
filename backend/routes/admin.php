<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\ContentController;
use App\Http\Controllers\Admin\GameController;
use App\Http\Controllers\Admin\GroupController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Middleware\Admin\RequirePermission;
use Illuminate\Support\Facades\Route;

Route::get('auth/me', [AuthController::class, 'detail'])->middleware('throttle:admin-read');
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:admin-login');
Route::middleware([RequirePermission::class, 'throttle:admin-read'])->group(function () {
    Route::get('overview', [OverviewController::class, 'detail'])->middleware(RequirePermission::class.':overview');
    Route::get('users', [UserController::class, 'list'])->middleware(RequirePermission::class.':users');
    Route::get('users/{id}', [UserController::class, 'detail'])->whereNumber('id')->middleware(RequirePermission::class.':users');
    Route::get('content/{type}', [ContentController::class, 'list'])->whereIn('type', ['post', 'comment'])->middleware(RequirePermission::class.':content');
    Route::get('content/{type}/{id}', [ContentController::class, 'detail'])->whereIn('type', ['post', 'comment'])->whereNumber('id')->middleware(RequirePermission::class.':content');
    Route::get('posts/{id}/images/{index}', [ContentController::class, 'image'])->whereNumber(['id', 'index'])->middleware(RequirePermission::class.':content');
    Route::get('games', [GameController::class, 'list'])->middleware(RequirePermission::class.':games');
    Route::get('games/{id}', [GameController::class, 'detail'])->whereNumber('id')->middleware(RequirePermission::class.':games');
    Route::get('groups', [GroupController::class, 'list'])->middleware(RequirePermission::class.':groups');
    Route::get('groups/{id}', [GroupController::class, 'detail'])->whereNumber('id')->middleware(RequirePermission::class.':groups');
    Route::get('reports', [ReportController::class, 'list'])->middleware(RequirePermission::class.':reports');
    Route::get('reports/{id}', [ReportController::class, 'detail'])->whereNumber('id')->middleware(RequirePermission::class.':reports');
    Route::get('accounts', [AccountController::class, 'list'])->middleware(RequirePermission::class.':accounts');
    Route::get('audit-logs', [OverviewController::class, 'logs'])->middleware(RequirePermission::class.':audit');
});
Route::middleware([RequirePermission::class, 'throttle:admin-write'])->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('auth/password', [AuthController::class, 'password']);
    Route::post('users/{id}', [UserController::class, 'edit'])->whereNumber('id')->middleware(RequirePermission::class.':users');
    Route::post('content/{type}/{id}', [ContentController::class, 'edit'])->whereIn('type', ['post', 'comment'])->whereNumber('id')->middleware(RequirePermission::class.':content');
    Route::post('games/{id}/cancel', [GameController::class, 'cancel'])->whereNumber('id')->middleware(RequirePermission::class.':games');
    Route::post('groups/{id}', [GroupController::class, 'edit'])->whereNumber('id')->middleware(RequirePermission::class.':groups');
    Route::post('reports/{id}', [ReportController::class, 'edit'])->whereNumber('id')->middleware(RequirePermission::class.':reports');
    Route::post('accounts', [AccountController::class, 'store'])->middleware(RequirePermission::class.':accounts');
    Route::post('accounts/{id}', [AccountController::class, 'edit'])->whereNumber('id')->middleware(RequirePermission::class.':accounts');
});
