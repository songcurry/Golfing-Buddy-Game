<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json(['name' => 'Ballmate API']));
Route::prefix('api')->group(base_path('routes/api.php'));
