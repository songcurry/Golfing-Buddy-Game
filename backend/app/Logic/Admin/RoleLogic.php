<?php

namespace App\Logic\Admin;

use App\Enums\AdminPermission;
use App\Enums\AdminRole;
use App\Exceptions\ApiException;
use App\Model\Admin\AdminAccountModel;
use App\Model\Admin\AdminRoleModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RoleLogic
{
    public static function installed(): bool
    {
        // No persistent cache: an imported schema takes effect on the next request.
        return Schema::hasTable('admin_roles');
    }

    public static function definition(string $code): ?array
    {
        if ($code === AdminRole::OWNER) {
            return ['code' => $code, 'name' => AdminRole::LABELS[$code], 'permissions' => AdminPermission::all(false, NavigationLogic::catalog())];
        }
        if (! self::installed()) {
            return isset(AdminRole::LABELS[$code]) ? ['code' => $code, 'name' => AdminRole::LABELS[$code], 'permissions' => AdminPermission::defaults($code)] : null;
        }
        $role = AdminRoleModel::where('code', $code)->where('is_on', 1)->where('is_enabled', 1)->first();

        return $role ? ['code' => $code, 'name' => $role->name, 'permissions' => AdminPermission::normalize($role->permissions_json, NavigationLogic::catalog())] : null;
    }

    public static function permissions(AdminAccountModel $admin): array
    {
        return self::definition($admin->role)['permissions'] ?? [];
    }

    public static function allows(AdminAccountModel $admin, string $permission): bool
    {
        return AdminPermission::allows(self::permissions($admin), $permission, NavigationLogic::catalog());
    }

    public static function options(): array
    {
        if (! self::installed()) {
            return AdminRole::LABELS;
        }

        return [AdminRole::OWNER => AdminRole::LABELS[AdminRole::OWNER], ...AdminRoleModel::where('is_on', 1)->where('is_enabled', 1)->where('code', '!=', AdminRole::OWNER)->orderBy('id')->pluck('name', 'code')->all()];
    }

    public static function list(array $data)
    {
        self::requireInstalled();
        $counts = AdminAccountModel::selectRaw('role, COUNT(*) as total')->groupBy('role')->pluck('total', 'role');

        return AdminRoleModel::where('is_on', 1)
            ->when(! empty($data['q']), fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$data['q'].'%')->orWhere('code', 'like', '%'.$data['q'].'%')))
            ->orderBy('id')->paginate(20)->through(fn ($role) => self::present($role, (int) ($counts[$role->code] ?? 0)));
    }

    public static function detail(int $id): array
    {
        self::requireInstalled();
        $role = AdminRoleModel::where('is_on', 1)->find($id) ?? throw new ApiException('角色不存在', 404);

        return self::present($role, AdminAccountModel::where('role', $role->code)->count());
    }

    public static function save(array $data, ?int $id = null): array
    {
        self::requireInstalled();

        return DB::transaction(function () use ($data, $id) {
            // Use the same lock order as account edits so role assignment cannot race deletion.
            $accounts = AdminAccountModel::orderBy('id')->lockForUpdate()->get();
            $actor = self::owner($accounts->firstWhere('id', Auth::guard('admin')->id()));
            $roles = AdminRoleModel::orderBy('id')->lockForUpdate()->get();
            $role = $id ? ($roles->first(fn ($role) => $role->id === $id && $role->is_on) ?? throw new ApiException('角色不存在', 404)) : new AdminRoleModel;
            if ($role->code === AdminRole::OWNER || ($data['code'] ?? '') === AdminRole::OWNER) {
                throw new ApiException('超级管理员拥有固定完整权限，不能修改');
            }
            if ($id && $role->updated_at !== (int) $data['updated_at']) {
                throw new ApiException('角色已被修改，请重新打开后再保存', 409);
            }
            $code = $id ? $role->code : $data['code'];
            if (! $id && $roles->contains('code', $code)) {
                throw new ApiException('角色标识已被使用，请使用其他标识');
            }
            $before = $role->exists ? $role->only(['code', 'name', 'description', 'permissions_json', 'is_enabled']) : [];
            $catalog = NavigationLogic::catalog();
            if (array_diff($data['permissions'], AdminPermission::all(true, $catalog))) {
                throw new ApiException('菜单或权限配置已变化，请重新打开角色后再保存', 409);
            }
            set_save_data($role, ['code' => $code, 'name' => $data['name'], 'description' => $data['description'] ?? '', 'permissions_json' => AdminPermission::normalize($data['permissions'], $catalog), 'is_enabled' => (int) $data['is_enabled']]);
            $role->save();
            foreach ($accounts->where('role', $code) as $account) {
                $account->auth_version = max(get_msectime(), $account->auth_version + 1);
                $account->save();
            }
            AuditLogic::record($actor, $id ? 'role.edit' : 'role.create', 'role', $role->id, $data['reason'], $before, $role->only(['code', 'name', 'description', 'permissions_json', 'is_enabled']));

            return self::present($role, $accounts->where('role', $code)->count());
        }, 3);
    }

    public static function destroy(array $data, int $id): void
    {
        self::requireInstalled();
        DB::transaction(function () use ($data, $id) {
            $accounts = AdminAccountModel::orderBy('id')->lockForUpdate()->get();
            $actor = self::owner($accounts->firstWhere('id', Auth::guard('admin')->id()));
            $role = AdminRoleModel::where('is_on', 1)->lockForUpdate()->find($id) ?? throw new ApiException('角色不存在', 404);
            if (array_key_exists($role->code, AdminRole::LABELS)) {
                throw new ApiException('内置角色不能删除，可调整权限或停用');
            }
            if ($role->updated_at !== (int) $data['updated_at']) {
                throw new ApiException('角色已被修改，请重新打开后再删除', 409);
            }
            if ($accounts->contains('role', $role->code)) {
                throw new ApiException('该角色仍分配给管理员，请先为这些账号更换角色');
            }
            $before = $role->only(['code', 'name', 'description', 'permissions_json', 'is_enabled']);
            $role->is_on = 0;
            $role->save();
            AuditLogic::record($actor, 'role.delete', 'role', $id, $data['reason'], $before, ['is_on' => 0]);
        }, 3);
    }

    private static function owner(?AdminAccountModel $actor): AdminAccountModel
    {
        if (! $actor || ! $actor->is_on || $actor->role !== AdminRole::OWNER) {
            throw new ApiException('仅超级管理员可以配置角色权限', 403);
        }

        return $actor;
    }

    private static function requireInstalled(): void
    {
        if (! self::installed()) {
            throw new ApiException('角色管理尚未启用，请先完成角色权限升级', 503);
        }
    }

    private static function present(AdminRoleModel $role, int $count): array
    {
        $catalog = NavigationLogic::catalog();

        return [...$role->toArray(), 'permissions' => $role->code === AdminRole::OWNER ? AdminPermission::all(false, $catalog) : AdminPermission::normalize($role->permissions_json, $catalog), 'accounts_count' => $count, 'is_builtin' => array_key_exists($role->code, AdminRole::LABELS)];
    }
}
