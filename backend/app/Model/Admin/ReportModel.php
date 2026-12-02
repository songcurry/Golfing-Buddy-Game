<?php

namespace App\Model\Admin;

use App\Model\BaseModel;
use App\Model\UserModel;

/**
 * @property int $id
 * @property int $user_id
 * @property string $target_type
 * @property int $target_id
 * @property string $reason
 * @property string $status
 * @property int $admin_id
 * @property string $resolution_note
 * @property int $resolved_at
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class ReportModel extends BaseModel
{
    protected $table = 'admin_reports';

    protected $casts = ['id' => 'integer', 'user_id' => 'integer', 'target_id' => 'integer', 'admin_id' => 'integer', 'resolved_at' => 'integer', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];

    public function reporter()
    {
        return $this->belongsTo(UserModel::class, 'user_id');
    }
}
