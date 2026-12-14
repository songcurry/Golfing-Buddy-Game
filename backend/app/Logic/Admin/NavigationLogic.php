<?php

namespace App\Logic\Admin;

use App\Enums\AdminNavigationKind;
use App\Enums\AdminPermission;
use App\Enums\AdminRole;
use App\Exceptions\ApiException;
use App\Model\Admin\AdminAccountModel;
use App\Model\Admin\AdminNavigationModel;
use App\Model\Admin\AdminRoleModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class NavigationLogic
{
    public static function installed(): bool
    {
        return Schema::hasTable('admin_menu_nodes');
    }

    public static function views(): array
    {
        return [...array_column(AdminPermission::CATALOG, 'label', 'key'), 'external' => '链接页面'];
    }

    public static function bindingOptions(): array
    {
        $options = [];
        foreach (AdminPermission::CATALOG as $section) {
            foreach ($section['actions'] as $code => $label) {
                $options[] = ['value' => $code, 'label' => $label, 'view_key' => $section['key']];
            }
        }

        return $options;
    }

    public static function catalog(): array
    {
        if (! self::installed()) {
            return array_map(fn ($section) => [...$section, 'binding' => $section['key'], 'action_bindings' => array_combine(array_keys($section['actions']), array_keys($section['actions']))], AdminPermission::CATALOG);
        }

        return self::catalogFromNodes(AdminNavigationModel::where('is_on', 1)->orderBy('sort_order')->orderBy('id')->get()->toArray());
    }

    public static function catalogFromNodes(array $nodes): array
    {
        $indexed = array_column($nodes, null, 'id');
        $catalog = [];
        foreach ($nodes as $menu) {
            if ($menu['kind'] !== AdminNavigationKind::MENU || ! self::enabled($menu, $indexed)) {
                continue;
            }
            $actions = $bindings = [];
            foreach ($nodes as $action) {
                if ($action['kind'] === AdminNavigationKind::PERMISSION && $action['parent_id'] === $menu['id'] && self::enabled($action, $indexed)) {
                    $actions[$action['code']] = $action['name'];
                    $bindings[$action['code']] = $action['binding'];
                }
            }
            $path = [];
            $parent = $indexed[$menu['parent_id']] ?? null;
            while ($parent) {
                array_unshift($path, $parent['name']);
                $parent = $indexed[$parent['parent_id']] ?? null;
            }
            $catalog[] = ['key' => $menu['code'], 'label' => $menu['name'], 'binding' => $menu['view_key'], 'owner_only' => self::protectedView($menu['view_key']), 'column_path' => $path, 'actions' => $actions, 'action_bindings' => $bindings];
        }

        return $catalog;
    }

    public static function resolveCode(string $code): ?string
    {
        $catalog = self::catalog();
        foreach ($catalog as $menu) {
            if ($menu['binding'] !== 'external' && $menu['binding'] === $code) {
                return $menu['key'];
            }
            foreach ($menu['action_bindings'] as $permission => $binding) {
                if ($binding !== '' && $binding === $code) {
                    return $permission;
                }
            }
        }
        // Registered application bindings cannot fall back to a different custom permission.
        if (in_array($code, AdminPermission::all(), true)) {
            return null;
        }

        return in_array($code, AdminPermission::all(false, $catalog), true) ? $code : null;
    }

    public static function capabilities(array $permissions): array
    {
        $capabilities = [];
        foreach (self::catalog() as $menu) {
            if (! in_array($menu['key'], $permissions, true)) {
                continue;
            }
            $capabilities[] = $menu['binding'];
            foreach ($menu['action_bindings'] as $code => $binding) {
                if ($binding && in_array($code, $permissions, true)) {
                    $capabilities[] = $binding;
                }
            }
        }

        return $capabilities;
    }

    public static function navigation(array $permissions): array
    {
        if (! self::installed()) {
            return [];
        }
        $nodes = AdminNavigationModel::where('is_on', 1)->orderBy('sort_order')->orderBy('id')->get()->toArray();
        $indexed = array_column($nodes, null, 'id');
        $build = function (int $parentId) use (&$build, $nodes, $indexed, $permissions): array {
            $tree = [];
            foreach ($nodes as $node) {
                if ($node['parent_id'] !== $parentId || $node['kind'] === AdminNavigationKind::PERMISSION || ! self::enabled($node, $indexed)) {
                    continue;
                }
                if ($node['kind'] === AdminNavigationKind::COLUMN) {
                    $children = $build($node['id']);
                    if ($children) {
                        $tree[] = ['id' => $node['id'], 'kind' => 'column', 'label' => $node['name'], 'children' => $children];
                    }
                } elseif (in_array($node['code'], $permissions, true)) {
                    $tree[] = ['id' => $node['id'], 'kind' => 'menu', 'key' => $node['view_key'] === 'external' ? 'link:'.$node['id'] : $node['view_key'], 'label' => $node['name'], 'permission' => $node['code'], 'icon' => $node['icon'], 'url' => $node['url'], 'children' => []];
                }
            }

            return $tree;
        };

        return $build(0);
    }

    public static function list(): array
    {
        self::requireInstalled();

        return AdminNavigationModel::where('is_on', 1)->orderBy('sort_order')->orderBy('id')->get()->map(fn ($node) => [...$node->toArray(), 'is_protected' => self::protectedView($node->view_key) || self::protectedBinding($node->binding)])->all();
    }

    public static function save(array $data, ?int $id = null): array
    {
        self::requireInstalled();

        return DB::transaction(function () use ($data, $id) {
            $accounts = AdminAccountModel::orderBy('id')->lockForUpdate()->get();
            $actor = self::owner($accounts->firstWhere('id', Auth::guard('admin')->id()));
            $roles = RoleLogic::installed() ? AdminRoleModel::orderBy('id')->lockForUpdate()->get() : collect();
            $all = AdminNavigationModel::orderBy('id')->lockForUpdate()->get();
            $node = $id ? ($all->first(fn ($node) => $node->id === $id && $node->is_on) ?? throw new ApiException('栏目、菜单或权限不存在', 404)) : new AdminNavigationModel;
            if ($id && $node->updated_at !== (int) $data['updated_at']) {
                throw new ApiException('配置已被修改，请重新打开后再保存', 409);
            }
            if ($id && $node->kind !== $data['kind']) {
                throw new ApiException('创建后不能更改节点类型');
            }
            $before = $node->exists ? $node->toArray() : [];
            $oldCode = $node->code;
            self::validateNode($data, $node, $all->where('is_on', 1)->keyBy('id')->all());
            if ($all->contains(fn ($item) => $item->code === $data['code'] && $item->id !== $id)) {
                throw new ApiException('code 已被使用，请使用其他 code');
            }
            set_save_data($node, $data, ['reason', 'updated_at']);
            $node->save();
            if ($oldCode && $oldCode !== $node->code) {
                foreach ($roles as $role) {
                    if (in_array($oldCode, $role->permissions_json, true)) {
                        $role->permissions_json = array_map(fn ($code) => $code === $oldCode ? $node->code : $code, $role->permissions_json);
                        $role->save();
                    }
                }
            }
            self::revoke($accounts);
            AuditLogic::record($actor, $id ? 'navigation.edit' : 'navigation.create', 'navigation', $node->id, $data['reason'], $before, $node->toArray());

            return $node->toArray();
        }, 3);
    }

    public static function destroy(array $data, int $id): void
    {
        self::requireInstalled();
        DB::transaction(function () use ($data, $id) {
            $accounts = AdminAccountModel::orderBy('id')->lockForUpdate()->get();
            $actor = self::owner($accounts->firstWhere('id', Auth::guard('admin')->id()));
            $roles = RoleLogic::installed() ? AdminRoleModel::orderBy('id')->lockForUpdate()->get() : collect();
            $nodes = AdminNavigationModel::where('is_on', 1)->orderBy('id')->lockForUpdate()->get();
            $node = $nodes->firstWhere('id', $id) ?? throw new ApiException('配置不存在', 404);
            if ($node->updated_at !== (int) $data['updated_at']) {
                throw new ApiException('配置已被修改，请重新打开后再删除', 409);
            }
            if (self::protectedView($node->view_key) || self::protectedBinding($node->binding)) {
                throw new ApiException('账号、角色和栏目配置入口及其权限不能删除');
            }
            if ($nodes->contains('parent_id', $id)) {
                throw new ApiException('请先移动或删除下级栏目、菜单和权限');
            }
            $before = $node->toArray();
            $node->is_on = 0;
            $node->save();
            foreach ($roles as $role) {
                if (in_array($node->code, $role->permissions_json, true)) {
                    $role->permissions_json = array_values(array_diff($role->permissions_json, [$node->code]));
                    $role->save();
                }
            }
            self::revoke($accounts);
            AuditLogic::record($actor, 'navigation.delete', 'navigation', $id, $data['reason'], $before, ['is_on' => 0]);
        }, 3);
    }

    private static function validateNode(array &$data, AdminNavigationModel $node, array $nodes): void
    {
        $kind = $data['kind'];
        $parentId = (int) $data['parent_id'];
        $parent = $nodes[$parentId] ?? null;
        if ($parentId && ! $parent) {
            throw new ApiException('上级节点不存在');
        }
        $expectedParent = $kind === AdminNavigationKind::PERMISSION ? AdminNavigationKind::MENU : AdminNavigationKind::COLUMN;
        if (($kind === AdminNavigationKind::PERMISSION && ! $parent) || ($parent && $parent->kind !== $expectedParent)) {
            throw new ApiException('栏目和菜单应放在栏目下，操作权限必须放在菜单下');
        }
        $cursor = $parent;
        $depth = $kind === AdminNavigationKind::COLUMN ? 1 : 0;
        while ($cursor) {
            if ($cursor->kind === AdminNavigationKind::COLUMN) {
                $depth++;
            }
            if ($cursor->id === $node->id || $depth > 5) {
                throw new ApiException('不能形成循环层级，栏目最多嵌套五层');
            }
            $cursor = $nodes[$cursor->parent_id] ?? null;
        }
        $data['view_key'] = $kind === AdminNavigationKind::MENU ? ($data['view_key'] ?? '') : '';
        $data['binding'] = $kind === AdminNavigationKind::PERMISSION ? ($data['binding'] ?? '') : '';
        $data['url'] = $data['view_key'] === 'external' ? ($data['url'] ?? '') : '';
        $data['icon'] = $kind === AdminNavigationKind::MENU ? ($data['icon'] ?? '◇') : '';
        $identity = $kind === AdminNavigationKind::MENU ? $data['view_key'] : $data['binding'];
        if (in_array($data['code'], AdminPermission::all(), true) && $identity !== $data['code']) {
            throw new ApiException('此 code 已保留给对应的内置功能，请使用其他 code');
        }
        if ($kind === AdminNavigationKind::MENU) {
            if (! array_key_exists($data['view_key'], self::views())) {
                throw new ApiException('请选择已接入的功能页面或链接页面');
            }
            if ($data['view_key'] !== 'external' && collect($nodes)->contains(fn ($item) => $item->view_key === $data['view_key'] && $item->id !== $node->id)) {
                throw new ApiException('该功能页面已有菜单，请编辑现有菜单');
            }
            if ($data['view_key'] === 'external' && (! filter_var($data['url'], FILTER_VALIDATE_URL) || ! in_array(parse_url($data['url'], PHP_URL_SCHEME), ['http', 'https'], true))) {
                throw new ApiException('链接页面必须填写有效的 HTTP 或 HTTPS 地址');
            }
            if ($node->exists && $node->view_key !== $data['view_key']) {
                throw new ApiException('菜单关联的功能页面创建后不能更改');
            }
        }
        if ($data['binding']) {
            $section = collect(AdminPermission::CATALOG)->firstWhere('key', $parent->view_key);
            if (! $section || ! array_key_exists($data['binding'], $section['actions'])) {
                throw new ApiException('操作关联必须属于上级菜单的功能');
            }
            if (collect($nodes)->contains(fn ($item) => $item->binding === $data['binding'] && $item->id !== $node->id)) {
                throw new ApiException('该管理操作已有关联权限，请编辑原权限');
            }
        }
        if ($node->exists && $node->binding !== $data['binding']) {
            throw new ApiException('权限关联的管理操作创建后不能更改');
        }
        // Keep the administration entrances and their ancestors available to the owner.
        if (self::protectedView($data['view_key']) || self::protectedBinding($data['binding'])) {
            if (! $data['is_enabled']) {
                throw new ApiException('账号、角色和栏目配置入口及其权限不能停用');
            }
            $cursor = $parent;
            while ($cursor) {
                if (! $cursor->is_enabled) {
                    throw new ApiException('管理配置入口不能放入已停用的栏目');
                }
                $cursor = $nodes[$cursor->parent_id] ?? null;
            }
        }
        if (! $data['is_enabled'] && $node->exists) {
            foreach ($nodes as $item) {
                if (! self::protectedView($item->view_key)) {
                    continue;
                }
                $cursor = $nodes[$item->parent_id] ?? null;
                while ($cursor) {
                    if ($cursor->id === $node->id) {
                        throw new ApiException('该栏目包含管理配置入口，不能停用');
                    }
                    $cursor = $nodes[$cursor->parent_id] ?? null;
                }
            }
        }
        $prospective = array_map(fn ($item) => $item->toArray(), $nodes);
        $candidateId = $node->id ?? -1;
        $prospective[$candidateId] = [...$node->toArray(), ...$data, 'id' => $candidateId, 'is_on' => 1];
        foreach ($prospective as $item) {
            if ((self::protectedView($item['view_key'] ?? '') || self::protectedBinding($item['binding'] ?? '')) && ! self::enabled($item, $prospective)) {
                throw new ApiException('管理配置入口及其上级栏目必须保持启用');
            }
            $columnDepth = 0;
            $visited = [];
            while ($item) {
                if (isset($visited[$item['id']]) || ($item['kind'] === AdminNavigationKind::COLUMN && ++$columnDepth > 5)) {
                    throw new ApiException('不能形成循环层级，栏目最多嵌套五层');
                }
                $visited[$item['id']] = true;
                $item = $prospective[$item['parent_id']] ?? null;
            }
        }
    }

    private static function enabled(array $node, array $indexed): bool
    {
        $visited = [];
        while (true) {
            if (! $node['is_on'] || ! $node['is_enabled'] || isset($visited[$node['id']])) {
                return false;
            }
            $visited[$node['id']] = true;
            if (! $node['parent_id']) {
                return true;
            }
            if (! isset($indexed[$node['parent_id']])) {
                return false;
            }
            $node = $indexed[$node['parent_id']];
        }
    }

    private static function protectedView(string $key): bool
    {
        return in_array($key, ['accounts', 'roles', 'navigation'], true);
    }

    private static function protectedBinding(string $binding): bool
    {
        return $binding !== '' && self::protectedView(explode('.', $binding)[0]);
    }

    private static function owner(?AdminAccountModel $admin): AdminAccountModel
    {
        if (! $admin || ! $admin->is_on || $admin->role !== AdminRole::OWNER) {
            throw new ApiException('仅超级管理员可以配置栏目、菜单和权限', 403);
        }

        return $admin;
    }

    private static function revoke($accounts): void
    {
        foreach ($accounts as $account) {
            if ($account->role !== AdminRole::OWNER) {
                $account->auth_version = max(get_msectime(), $account->auth_version + 1);
                $account->save();
            }
        }
    }

    private static function requireInstalled(): void
    {
        if (! self::installed()) {
            throw new ApiException('栏目菜单配置尚未启用，请先完成配置升级', 503);
        }
    }
}
