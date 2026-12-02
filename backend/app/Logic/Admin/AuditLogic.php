<?php

namespace App\Logic\Admin;

use App\Model\Admin\AdminAccountModel;
use App\Model\Admin\AuditLogModel;

class AuditLogic
{
    public static function record(AdminAccountModel $admin, string $action, string $type, int $id, string $reason, array $before, array $after): void
    {
        AuditLogModel::create(['admin_id' => $admin->id, 'admin_name' => $admin->name, 'action' => $action, 'target_type' => $type, 'target_id' => $id, 'reason' => $reason, 'before_json' => $before, 'after_json' => $after]);
    }

    public static function list(array $data)
    {
        return AuditLogModel::where('is_on', 1)
            ->when(! empty($data['q']), fn ($query) => $query->where(fn ($query) => $query->where('admin_name', 'like', '%'.$data['q'].'%')->orWhere('action', 'like', '%'.$data['q'].'%')->orWhere('reason', 'like', '%'.$data['q'].'%')))
            ->when(! empty($data['action']), fn ($query) => $query->where('action', $data['action']))
            ->when(! empty($data['target_type']), fn ($query) => $query->where('target_type', $data['target_type']))
            ->when(! empty($data['target_id']), fn ($query) => $query->where('target_id', $data['target_id']))
            ->orderByDesc('id')->paginate(20);
    }
}
