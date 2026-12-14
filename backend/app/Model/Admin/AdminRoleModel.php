<?php

namespace App\Model\Admin;

use App\Model\BaseModel;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $description
 * @property array $permissions_json
 * @property int $is_enabled
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class AdminRoleModel extends BaseModel
{
    protected $table = 'admin_roles';

    protected $casts = ['id' => 'integer', 'permissions_json' => 'array', 'is_enabled' => 'integer', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];
}
