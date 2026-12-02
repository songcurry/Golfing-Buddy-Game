<?php

namespace App\Model\Admin;

use App\Model\BaseModel;

/**
 * @property int $id
 * @property string $target_type
 * @property int $target_id
 * @property bool $is_hidden
 * @property string $reason
 * @property int $admin_id
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class ContentControlModel extends BaseModel
{
    protected $table = 'admin_content_controls';

    protected $casts = ['id' => 'integer', 'target_id' => 'integer', 'is_hidden' => 'boolean', 'admin_id' => 'integer', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];
}
