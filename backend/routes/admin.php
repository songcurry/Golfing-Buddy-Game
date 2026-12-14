<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\ContentController;
use App\Http\Controllers\Admin\GameController;
use App\Http\Controllers\Admin\GroupController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\NavigationController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Middleware\Admin\RequirePermission;
use Illuminate\Support\Facades\Route;

Route::get('auth/me', [AuthController::class, 'detail'])->middleware('throttle:admin-read');
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:admin-login');
Route::middleware([RequirePermission::class, 'throttle:admin-read'])->group(function () {
    Route::get('overview', [OverviewController::class, 'detail'])->middleware('permission.code:overview');
    Route::get('users', [UserController::class, 'list'])->middleware('permission.code:users');
    Route::get('users/{id}', [UserController::class, 'detail'])->whereNumber('id')->middleware('permission.code:users');
    Route::get('content/{type}', [ContentController::class, 'list'])->whereIn('type', ['post', 'comment'])->middleware('permission.code:content');
    Route::get('content/{type}/{id}', [ContentController::class, 'detail'])->whereIn('type', ['post', 'comment'])->whereNumber('id')->middleware('permission.code:content');
    Route::get('posts/{id}/images/{index}', [ContentController::class, 'image'])->whereNumber(['id', 'index'])->middleware('permission.code:content');
    Route::get('games', [GameController::class, 'list'])->middleware('permission.code:games');
    Route::get('games/{id}', [GameController::class, 'detail'])->whereNumber('id')->middleware('permission.code:games');
    Route::get('groups', [GroupController::class, 'list'])->middleware('permission.code:groups');
    Route::get('groups/{id}', [GroupController::class, 'detail'])->whereNumber('id')->middleware('permission.code:groups');
    Route::get('reports', [ReportController::class, 'list'])->middleware('permission.code:reports');
    Route::get('reports/{id}', [ReportController::class, 'detail'])->whereNumber('id')->middleware('permission.code:reports');
    Route::get('accounts', [AccountController::class, 'list'])->middleware('permission.code:accounts');
    Route::get('roles', [RoleController::class, 'list'])->middleware('permission.code:roles');
    Route::get('roles/{id}', [RoleController::class, 'detail'])->whereNumber('id')->middleware('permission.code:roles');
    Route::get('navigation', [NavigationController::class, 'list'])->middleware('permission.code:navigation');
    Route::get('audit-logs', [OverviewController::class, 'logs'])->middleware('permission.code:audit');
});
Route::middleware([RequirePermission::class, 'throttle:admin-write'])->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('auth/password', [AuthController::class, 'password']);
    Route::post('users/{id}', [UserController::class, 'edit'])->whereNumber('id')->middleware('permission.code:users.edit');
    Route::post('content/{type}/{id}', [ContentController::class, 'edit'])->whereIn('type', ['post', 'comment'])->whereNumber('id')->middleware('permission.code:content.edit');
    Route::post('games/{id}/cancel', [GameController::class, 'cancel'])->whereNumber('id')->middleware('permission.code:games.cancel');
    Route::post('groups/{id}', [GroupController::class, 'edit'])->whereNumber('id')->middleware('permission.code:groups.edit');
    Route::post('reports/{id}', [ReportController::class, 'edit'])->whereNumber('id')->middleware('permission.code:reports.resolve');
    Route::post('accounts', [AccountController::class, 'store'])->middleware('permission.code:accounts.create');
    Route::post('accounts/{id}', [AccountController::class, 'edit'])->whereNumber('id')->middleware('permission.code:accounts.edit');
    Route::post('roles', [RoleController::class, 'store'])->middleware('permission.code:roles.create');
    Route::post('roles/{id}', [RoleController::class, 'edit'])->whereNumber('id')->middleware('permission.code:roles.edit');
    Route::post('navigation', [NavigationController::class, 'store'])->middleware('permission.code:navigation.create');
    Route::post('navigation/{id}', [NavigationController::class, 'edit'])->whereNumber('id')->middleware('permission.code:navigation.edit');
    Route::delete('navigation/{id}', [NavigationController::class, 'destroy'])->whereNumber('id')->middleware('permission.code:navigation.delete');
    Route::delete('roles/{id}', [RoleController::class, 'destroy'])->whereNumber('id')->middleware('permission.code:roles.delete');
});
