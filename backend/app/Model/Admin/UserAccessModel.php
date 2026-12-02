<?php

namespace App\Model\Admin;

use App\Model\BaseModel;

/**
 * @property int $id
 * @property int $user_id
 * @property bool $is_suspended
 * @property array $denied_features_json
 * @property string $reason
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class UserAccessModel extends BaseModel
{
    protected $table = 'user_access';

    protected $casts = ['id' => 'integer', 'user_id' => 'integer', 'is_suspended' => 'boolean', 'denied_features_json' => 'array', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];
}
