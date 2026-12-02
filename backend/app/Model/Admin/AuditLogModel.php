<?php

namespace App\Model\Admin;

use App\Model\BaseModel;

/**
 * @property int $id
 * @property int $admin_id
 * @property string $admin_name
 * @property string $action
 * @property string $target_type
 * @property int $target_id
 * @property string $reason
 * @property array $before_json
 * @property array $after_json
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class AuditLogModel extends BaseModel
{
    protected $table = 'admin_audit_logs';

    protected $casts = ['id' => 'integer', 'admin_id' => 'integer', 'target_id' => 'integer', 'before_json' => 'array', 'after_json' => 'array', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];
}
