<?php

use App\Modules\Community\Providers\RouteServiceProvider;
use App\Providers\AdminServiceProvider;
use App\Providers\AppServiceProvider;

return [AppServiceProvider::class, RouteServiceProvider::class, App\Modules\Chat\Providers\RouteServiceProvider::class, App\Modules\Region\Providers\RouteServiceProvider::class, AdminServiceProvider::class];
