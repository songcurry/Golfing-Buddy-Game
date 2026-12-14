<?php

namespace Tests\Unit;

use App\Enums\AdminPermission;
use App\Enums\AdminRole;
use PHPUnit\Framework\TestCase;

final class AdminPermissionTest extends TestCase
{
    public function test_menu_access_does_not_grant_write_access(): void
    {
        foreach (['users.edit', 'posts.edit', 'comments.edit', 'games.cancel', 'groups.edit', 'reports.resolve'] as $action) {
            $menu = explode('.', $action)[0];
            self::assertTrue(AdminPermission::allows([$menu], $menu));
            self::assertFalse(AdminPermission::allows([$menu], $action));
            self::assertFalse(AdminPermission::allows([$action], $action));
            self::assertTrue(AdminPermission::allows([$menu, $action], $action));
        }
    }

    public function test_post_and_comment_permissions_are_independent_and_reserved_permissions_are_removed(): void
    {
        $permissions = AdminPermission::normalize(['posts', 'posts.edit', 'comments.edit', 'roles', 'roles.edit', 'accounts', 'accounts.edit', 'unknown']);
        self::assertSame(['posts', 'posts.edit'], $permissions);
        self::assertFalse(AdminPermission::allows($permissions, 'comments'));
    }

    public function test_legacy_roles_keep_existing_business_permissions_and_unknown_roles_fail_closed(): void
    {
        self::assertSame([], AdminPermission::defaults('missing'));
        self::assertContains('roles.edit', AdminPermission::defaults(AdminRole::OWNER));
        self::assertNotContains('accounts', AdminPermission::defaults(AdminRole::ADMIN));
        self::assertContains('games.cancel', AdminPermission::defaults(AdminRole::ADMIN));
        self::assertContains('posts.edit', AdminPermission::defaults(AdminRole::MODERATOR));
        self::assertContains('comments.edit', AdminPermission::defaults(AdminRole::MODERATOR));
        self::assertNotContains('users', AdminPermission::defaults(AdminRole::MODERATOR));
    }
}
