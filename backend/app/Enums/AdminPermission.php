<?php

namespace App\Enums;

final class AdminPermission
{
    public const CATALOG = [
        ['key' => 'overview', 'label' => '数据概览', 'actions' => []],
        ['key' => 'users', 'label' => '球友管理', 'actions' => ['users.edit' => '修改资料与球友权限']],
        ['key' => 'posts', 'label' => '帖子管理', 'actions' => ['posts.edit' => '下架 / 恢复帖子']],
        ['key' => 'comments', 'label' => '评论管理', 'actions' => ['comments.edit' => '下架 / 恢复评论']],
        ['key' => 'games', 'label' => '球局管理', 'actions' => ['games.cancel' => '取消球局']],
        ['key' => 'groups', 'label' => '群聊管理', 'actions' => ['groups.edit' => '停用 / 恢复群聊']],
        ['key' => 'reports', 'label' => '举报处理', 'actions' => ['reports.resolve' => '处理 / 驳回举报']],
        ['key' => 'accounts', 'label' => '管理员账号', 'owner_only' => true, 'actions' => ['accounts.create' => '创建管理员', 'accounts.edit' => '编辑账号 / 分配角色 / 重置密码']],
        ['key' => 'roles', 'label' => '角色权限', 'owner_only' => true, 'actions' => ['roles.create' => '创建角色', 'roles.edit' => '编辑角色与权限', 'roles.delete' => '删除角色']],
        ['key' => 'navigation', 'label' => '栏目菜单权限', 'owner_only' => true, 'actions' => ['navigation.create' => '新增栏目菜单权限', 'navigation.edit' => '修改栏目菜单权限', 'navigation.delete' => '删除栏目菜单权限']],
        ['key' => 'audit', 'label' => '操作日志', 'actions' => []],
    ];

    public static function all(bool $assignableOnly = false, array $catalog = self::CATALOG): array
    {
        $permissions = [];
        foreach ($catalog as $section) {
            if ($assignableOnly && ($section['owner_only'] ?? false)) {
                continue;
            }
            $permissions[] = $section['key'];
            array_push($permissions, ...array_keys($section['actions']));
        }

        return $permissions;
    }

    public static function defaults(string $role): array
    {
        if ($role === AdminRole::OWNER) {
            return self::all();
        }
        $menus = match ($role) {
            AdminRole::ADMIN => ['overview', 'users', 'posts', 'comments', 'games', 'groups', 'reports', 'audit'],
            AdminRole::MODERATOR => ['overview', 'posts', 'comments', 'reports'],
            default => [],
        };

        return array_values(array_filter(self::all(true), fn ($permission) => in_array(explode('.', $permission)[0], $menus, true)));
    }

    public static function normalize(array $permissions, array $catalog = self::CATALOG): array
    {
        $normalized = [];
        foreach ($catalog as $section) {
            if (($section['owner_only'] ?? false) || ! in_array($section['key'], $permissions, true)) {
                continue;
            }
            $normalized[] = $section['key'];
            foreach (array_keys($section['actions']) as $code) {
                if (in_array($code, $permissions, true)) {
                    $normalized[] = $code;
                }
            }
        }

        return $normalized;
    }

    public static function allows(array $permissions, string $permission, array $catalog = self::CATALOG): bool
    {
        foreach ($catalog as $section) {
            if ($permission === $section['key'] || array_key_exists($permission, $section['actions'])) {
                return in_array($permission, $permissions, true) && in_array($section['key'], $permissions, true);
            }
        }

        return false;
    }
}
