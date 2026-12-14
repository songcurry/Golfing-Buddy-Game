<?php

namespace Tests\Integration;

use App\Enums\AdminPermission;
use App\Model\Admin\AdminAccountModel;
use App\Model\Admin\AdminRoleModel;
use App\Model\Admin\AuditLogModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class AdminRoleWorkflowTest extends TestCase
{
    private bool $started = false;

    private AdminAccountModel $owner;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('BALLMATE_MYSQL_TESTS') !== '1') {
            $this->markTestSkipped('Requires local MySQL and upgrade-admin-roles.sql.');
        }
        if (config('database.connections.mysql.database') !== 'ballmate') {
            throw new \RuntimeException('Requires dedicated ballmate database.');
        }
        if (! Schema::hasTable('admin_roles')) {
            $this->markTestSkipped('Import upgrade-admin-roles.sql before running role workflows.');
        }
        DB::beginTransaction();
        $this->started = true;
        config(['hashing.bcrypt.rounds' => 4]);
        $this->owner = $this->account('owner');
        $this->asAdmin($this->owner);
    }

    protected function tearDown(): void
    {
        if ($this->started) {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }
        parent::tearDown();
    }

    private function account(string $role): AdminAccountModel
    {
        return AdminAccountModel::create(['username' => 'test_'.bin2hex(random_bytes(6)), 'name' => '角色验证管理员', 'password' => Hash::make('admin-test-password'), 'role' => $role, 'auth_version' => get_msectime(), 'last_login_at' => 0]);
    }

    private function asAdmin(AdminAccountModel $admin, ?int $version = null): void
    {
        $this->actingAs($admin, 'admin')->withSession(['admin_auth_version' => $version ?? $admin->auth_version]);
        Auth::shouldUse('web');
    }

    private function role(array $permissions = ['users']): array
    {
        return $this->postJson('/api/admin/roles', ['code' => 'test_'.bin2hex(random_bytes(5)), 'name' => '业务观察员', 'description' => '只查看已分配功能', 'is_enabled' => true, 'permissions' => $permissions, 'reason' => '验证按职责分配权限'])->assertCreated()->json('data');
    }

    private function edit(array $role, array $overrides = []): array
    {
        return array_replace(['name' => $role['name'], 'description' => $role['description'], 'is_enabled' => (bool) $role['is_enabled'], 'permissions' => $role['permissions'], 'reason' => '调整管理职责', 'updated_at' => $role['updated_at']], $overrides);
    }

    public function test_custom_role_is_listed_and_can_be_assigned_to_an_account(): void
    {
        $role = $this->role(['posts']);
        $this->getJson('/api/admin/roles?q='.$role['code'])->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.accounts_count', 0);
        $this->getJson('/api/admin/auth/me')->assertOk()->assertJsonPath('data.metadata.roles.'.$role['code'], '业务观察员');
        $payload = ['username' => 'test_'.bin2hex(random_bytes(6)), 'name' => '帖子观察员', 'role' => $role['code'], 'is_on' => true, 'password' => 'admin-test-password', 'password_confirmation' => 'admin-test-password', 'reason' => '分配只读帖子职责'];
        $this->postJson('/api/admin/accounts', $payload)->assertCreated()->assertJsonPath('data.permissions', ['posts']);
        $this->getJson('/api/admin/roles/'.$role['id'])->assertOk()->assertJsonPath('data.accounts_count', 1);
        self::assertSame(1, AuditLogModel::where('target_type', 'role')->where('target_id', $role['id'])->where('action', 'role.create')->count());
    }

    public function test_read_only_roles_cannot_invoke_any_business_write_endpoint_directly(): void
    {
        $role = $this->role(['users', 'posts', 'comments', 'games', 'groups', 'reports']);
        $this->asAdmin($this->account($role['code']));
        $this->getJson('/api/admin/users')->assertOk();
        foreach (['users/1', 'content/post/1', 'content/comment/1', 'games/1/cancel', 'groups/1', 'reports/1', 'accounts', 'roles', 'roles/1'] as $path) {
            $this->postJson('/api/admin/'.$path, [])->assertForbidden();
        }
        $this->deleteJson('/api/admin/roles/1', [])->assertForbidden();
    }

    public function test_post_and_comment_routes_and_images_check_independent_permissions(): void
    {
        $role = $this->role(['comments', 'comments.edit']);
        $this->asAdmin($this->account($role['code']));
        $this->getJson('/api/admin/content/comment')->assertOk();
        $this->getJson('/api/admin/content/post')->assertForbidden();
        $this->getJson('/api/admin/posts/1/images/0')->assertForbidden();
        $this->postJson('/api/admin/content/post/1', [])->assertForbidden();
        $this->postJson('/api/admin/content/comment/1', [])->assertUnprocessable();
        $this->getJson('/api/admin/overview')->assertForbidden();
    }

    public function test_role_permission_changes_revoke_sessions_and_new_logins_use_new_permissions(): void
    {
        $role = $this->role(['users']);
        $admin = $this->account($role['code']);
        $oldVersion = $admin->auth_version;
        $this->postJson('/api/admin/roles/'.$role['id'], $this->edit($role, ['permissions' => ['comments']]))->assertOk();
        self::assertGreaterThan($oldVersion, $admin->fresh()->auth_version);
        $this->asAdmin($admin->fresh(), $oldVersion);
        $this->getJson('/api/admin/users')->assertUnauthorized();
        $this->postJson('/api/admin/auth/login', ['username' => $admin->username, 'password' => 'admin-test-password'])->assertOk()->assertJsonPath('data.admin.permissions', ['comments']);
        $this->getJson('/api/admin/users')->assertForbidden();
        $this->getJson('/api/admin/content/comment')->assertOk();
    }

    public function test_disabled_role_blocks_login_and_revokes_existing_sessions(): void
    {
        $role = $this->role();
        $admin = $this->account($role['code']);
        $this->postJson('/api/admin/roles/'.$role['id'], $this->edit($role, ['is_enabled' => false]))->assertOk();
        $this->asAdmin($admin->fresh());
        $this->getJson('/api/admin/users')->assertUnauthorized();
        $this->postJson('/api/admin/auth/login', ['username' => $admin->username, 'password' => 'admin-test-password'])->assertForbidden();
        $this->asAdmin($this->owner);
        $this->getJson('/api/admin/auth/me')->assertJsonMissingPath('data.metadata.roles.'.$role['code']);
    }

    public function test_owner_role_cannot_be_modified_even_with_a_valid_version(): void
    {
        $ownerRole = AdminRoleModel::where('code', 'owner')->firstOrFail();
        $this->postJson('/api/admin/roles/'.$ownerRole->id, ['name' => '缩减权限', 'description' => '', 'is_enabled' => false, 'permissions' => [], 'reason' => '尝试修改内置超级管理员', 'updated_at' => $ownerRole->updated_at])->assertUnprocessable();
        $this->deleteJson('/api/admin/roles/'.$ownerRole->id, ['reason' => '尝试删除超级管理员', 'updated_at' => $ownerRole->updated_at])->assertUnprocessable();
        $this->getJson('/api/admin/auth/me')->assertOk()->assertJsonPath('data.admin.permissions', AdminPermission::all());
    }

    public function test_stale_updates_and_duplicate_role_codes_are_rejected(): void
    {
        $role = $this->role();
        $payload = $this->edit($role, ['name' => '更新后的角色']);
        $this->postJson('/api/admin/roles/'.$role['id'], $payload)->assertOk();
        $this->postJson('/api/admin/roles/'.$role['id'], $payload)->assertStatus(409);
        $this->deleteJson('/api/admin/roles/'.$role['id'], ['reason' => '旧表单尝试删除', 'updated_at' => $role['updated_at']])->assertStatus(409);
        $duplicate = $this->edit($role);
        unset($duplicate['updated_at']);
        $this->postJson('/api/admin/roles', [...$duplicate, 'code' => $role['code']])->assertUnprocessable()->assertJsonPath('message', '角色标识已被使用，请使用其他标识');
    }

    public function test_assigned_roles_cannot_be_deleted_even_when_the_account_is_disabled(): void
    {
        $role = $this->role();
        $admin = $this->account($role['code']);
        $admin->is_on = 0;
        $admin->save();
        $this->deleteJson('/api/admin/roles/'.$role['id'], ['reason' => '尝试删除已分配角色', 'updated_at' => $role['updated_at']])->assertUnprocessable();
    }

    public function test_unused_custom_roles_are_soft_deleted_and_cannot_be_used_for_accounts(): void
    {
        $role = $this->role();
        $this->deleteJson('/api/admin/roles/'.$role['id'], ['reason' => '职责已撤销', 'updated_at' => $role['updated_at']])->assertOk();
        self::assertSame(0, AdminRoleModel::findOrFail($role['id'])->is_on);
        $this->getJson('/api/admin/roles/'.$role['id'])->assertNotFound();
        $this->postJson('/api/admin/accounts', ['username' => 'test_'.bin2hex(random_bytes(6)), 'name' => '无效角色账号', 'role' => $role['code'], 'is_on' => true, 'password' => 'admin-test-password', 'password_confirmation' => 'admin-test-password', 'reason' => '尝试分配已删除角色'])->assertUnprocessable();
        self::assertSame(1, AuditLogModel::where('target_type', 'role')->where('target_id', $role['id'])->where('action', 'role.delete')->count());
    }

    public function test_overview_does_not_leak_counts_or_activity_outside_granted_menus(): void
    {
        $role = $this->role(['overview', 'comments']);
        $this->asAdmin($this->account($role['code']));
        $this->getJson('/api/admin/overview')->assertOk()->assertJsonPath('data.counts', [])->assertJsonCount(0, 'data.recent_reports')->assertJsonCount(0, 'data.recent_logs')->assertJsonMissingPath('data.days.0.users')->assertJsonMissingPath('data.days.0.posts')->assertJsonMissingPath('data.days.0.games');
    }

    public function test_non_owner_cannot_assign_itself_a_more_powerful_role(): void
    {
        $role = $this->role(['users', 'users.edit']);
        $admin = $this->account($role['code']);
        $this->asAdmin($admin);
        $this->postJson('/api/admin/accounts/'.$admin->id, ['role' => 'owner'])->assertForbidden();
        $this->postJson('/api/admin/roles/'.$role['id'], ['permissions' => ['roles', 'roles.edit']])->assertForbidden();
        self::assertSame($role['code'], $admin->fresh()->role);
    }
}
