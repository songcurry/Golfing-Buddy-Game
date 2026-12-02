<?php

use App\Modules\Region\Http\Controllers\Api\RegionController;
use Illuminate\Support\Facades\Route;

Route::get('/', [RegionController::class, 'list']);
Route::get('bootstrap', [RegionController::class, 'bootstrap']);
Route::get('subtree', [RegionController::class, 'subtree']);
