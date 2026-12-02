<?php

namespace App\Logic\Admin;

use App\Enums\AdminRole;
use App\Enums\ModerationTarget;
use App\Enums\ReportStatus;
use App\Enums\UserFeature;
use App\Exceptions\ApiException;
use App\Model\Admin\AdminAccountModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthLogic
{
    public static function login(array $data): array
    {
        $admin = DB::transaction(function () use ($data) {
            $admin = AdminAccountModel::where('username', mb_strtolower($data['username']))->where('is_on', 1)->lockForUpdate()->first();
            if (! $admin || ! Hash::check($data['password'], $admin->password)) {
                throw new ApiException('账号或密码不正确，或账号已停用', 401);
            }
            $admin->last_login_at = get_msectime();
            $admin->save();
            AuditLogic::record($admin, 'admin.login', 'admin', $admin->id, '管理员登录', [], []);

            return $admin;
        });
        Auth::guard('admin')->login($admin);
        request()->session()->regenerate();
        request()->session()->put('admin_auth_version', $admin->auth_version);

        return self::present($admin);
    }

    public static function current(): ?AdminAccountModel
    {
        $admin = Auth::guard('admin')->user();
        if ($admin && (! $admin->is_on || (int) request()->session()->get('admin_auth_version', -1) !== $admin->auth_version)) {
            self::logout();

            return null;
        }

        return $admin;
    }

    public static function present(AdminAccountModel $admin): array
    {
        return [...$admin->toArray(), 'role_label' => AdminRole::LABELS[$admin->role] ?? '无权限', 'permissions' => AdminRole::PERMISSIONS[$admin->role] ?? []];
    }

    public static function metadata(): array
    {
        return ['roles' => AdminRole::LABELS, 'features' => UserFeature::LABELS, 'target_types' => ModerationTarget::LABELS, 'report_statuses' => ReportStatus::LABELS];
    }

    public static function logout(): void
    {
        Auth::guard('admin')->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();
    }

    public static function password(array $data): void
    {
        DB::transaction(function () use ($data) {
            $admin = AdminAccountModel::lockForUpdate()->findOrFail(Auth::guard('admin')->id());
            if (! Hash::check($data['current_password'], $admin->password)) {
                throw new ApiException('当前密码不正确');
            }
            $admin->password = Hash::make($data['password']);
            $admin->auth_version = max(get_msectime(), $admin->auth_version + 1);
            $admin->save();
            AuditLogic::record($admin, 'admin.password', 'admin', $admin->id, '管理员修改本人密码', [], ['sessions_revoked' => true]);
        });
        self::logout();
    }
}
