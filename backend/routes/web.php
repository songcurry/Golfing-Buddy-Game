<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json(['name' => 'Ballmate API']));
Route::prefix('api')->group(base_path('routes/api.php'));
Route::prefix('api/admin')->group(base_path('routes/admin.php'));
