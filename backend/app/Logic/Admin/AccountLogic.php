<?php

namespace App\Logic\Admin;

use App\Enums\AdminRole;
use App\Exceptions\ApiException;
use App\Model\Admin\AdminAccountModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AccountLogic
{
    public static function list(array $data)
    {
        return AdminAccountModel::when(! empty($data['q']), fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$data['q'].'%')->orWhere('username', 'like', '%'.$data['q'].'%')))->orderBy('id')->paginate(20)->through(fn ($admin) => AuthLogic::present($admin));
    }

    public static function save(array $data, ?int $id = null): array
    {
        return DB::transaction(function () use ($data, $id) {
            // Serializes account changes, including cross-demotions and username creation.
            $accounts = AdminAccountModel::orderBy('id')->lockForUpdate()->get();
            $actor = $accounts->firstWhere('id', Auth::guard('admin')->id());
            if (! $actor || ! $actor->is_on || $actor->role !== AdminRole::OWNER) {
                throw new ApiException('仅超级管理员可以管理后台账号', 403);
            }
            if (! RoleLogic::definition($data['role'])) {
                throw new ApiException('请选择存在且已启用的角色');
            }
            $admin = $id ? ($accounts->firstWhere('id', $id) ?? throw new ApiException('管理员不存在', 404)) : new AdminAccountModel;
            if ($id && $admin->updated_at !== (int) $data['updated_at']) {
                throw new ApiException('管理员信息已变化，请重新载入', 409);
            }
            if ($id === $actor->id && ($data['role'] !== $actor->role || (int) $data['is_on'] !== $actor->is_on)) {
                throw new ApiException('不能停用自己或修改自己的管理角色');
            }
            if ($id === $actor->id && ! empty($data['password'])) {
                throw new ApiException('修改本人密码请使用右上角的修改密码入口');
            }
            $username = mb_strtolower($data['username']);
            if ($accounts->contains(fn ($item) => $item->username === $username && $item->id !== $id)) {
                throw new ApiException('后台账号已存在');
            }
            $before = $admin->exists ? $admin->only(['username', 'name', 'role', 'is_on']) : [];
            $revoke = ! $admin->exists || $admin->role !== $data['role'] || $admin->is_on !== (int) $data['is_on'] || $admin->username !== $username || ! empty($data['password']);
            set_save_data($admin, ['username' => $username, 'name' => $data['name'], 'role' => $data['role'], 'is_on' => (int) $data['is_on']]);
            if (! empty($data['password'])) {
                $admin->password = Hash::make($data['password']);
            }
            if ($revoke) {
                $admin->auth_version = max(get_msectime(), (int) $admin->auth_version + 1);
            }
            $admin->save();
            if ($admin->is_on !== (int) $data['is_on']) {
                $admin->is_on = (int) $data['is_on'];
                $admin->save();
            }
            AuditLogic::record($actor, $id ? 'admin.edit' : 'admin.create', 'admin', $admin->id, $data['reason'], $before, [...$admin->only(['username', 'name', 'role', 'is_on']), 'sessions_revoked' => $revoke]);

            return AuthLogic::present($admin);
        }, 3);
    }
}
