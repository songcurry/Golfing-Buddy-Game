<?php

use App\Model\Admin\AdminAccountModel;
use App\Model\UserModel;

return [
    'defaults' => ['guard' => 'web', 'passwords' => 'users'],
    'guards' => ['web' => ['driver' => 'session', 'provider' => 'users'], 'admin' => ['driver' => 'session', 'provider' => 'admins']],
    'providers' => ['users' => ['driver' => 'eloquent', 'model' => UserModel::class], 'admins' => ['driver' => 'eloquent', 'model' => AdminAccountModel::class]],
];
