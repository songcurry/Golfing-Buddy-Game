<?php

namespace App\Modules\Region\Model;

use App\Model\BaseModel;

/**
 * @property int $id
 * @property string $code
 * @property string $parent_code
 * @property string $name
 * @property int $level
 * @property bool $has_children
 * @property string $data_version
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class RegionModel extends BaseModel
{
    protected $table = 'address_regions';

    protected $casts = ['id' => 'integer', 'code' => 'string', 'parent_code' => 'string', 'level' => 'integer', 'has_children' => 'boolean', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];
}
