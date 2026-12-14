<?php

namespace App\Model\Admin;

use App\Model\BaseModel;

/**
 * @property int $id
 * @property int $parent_id
 * @property string $kind
 * @property string $name
 * @property string $code
 * @property string $view_key
 * @property string $binding
 * @property string $url
 * @property string $icon
 * @property int $sort_order
 * @property int $is_enabled
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class AdminNavigationModel extends BaseModel
{
    protected $table = 'admin_menu_nodes';

    protected $casts = ['id' => 'integer', 'parent_id' => 'integer', 'sort_order' => 'integer', 'is_enabled' => 'integer', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];
}
