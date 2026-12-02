<?php

namespace App\Model\Admin;

use App\Model\BaseModel;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;

/**
 * @property int $id
 * @property string $username
 * @property string $name
 * @property string $password
 * @property string $role
 * @property int $auth_version
 * @property int $last_login_at
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class AdminAccountModel extends BaseModel implements AuthenticatableContract
{
    use Authenticatable;

    protected $table = 'admin_accounts';

    protected $hidden = ['password', 'auth_version'];

    protected $casts = ['id' => 'integer', 'auth_version' => 'integer', 'last_login_at' => 'integer', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];
}
