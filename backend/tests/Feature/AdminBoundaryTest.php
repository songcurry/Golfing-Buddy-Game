<?php

namespace Tests\Feature;

use App\Model\Admin\AdminAccountModel;
use App\Model\UserModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class AdminBoundaryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::shouldReceive('hasTable')->with('admin_roles')->andReturn(false);
        Schema::shouldReceive('hasTable')->with('admin_menu_nodes')->andReturn(false);
    }

    private function admin(string $role = 'owner'): void
    {
        $admin = new AdminAccountModel;
        $admin->forceFill(['id' => 1, 'name' => '边界测试管理员', 'role' => $role, 'auth_version' => 10, 'is_on' => 1]);
        $this->actingAs($admin, 'admin')->withSession(['admin_auth_version' => 10]);
        Auth::shouldUse('web');
    }

    public function test_guest_can_initialize_admin_csrf_without_database_access(): void
    {
        $this->getJson('/api/admin/auth/me')->assertOk()->assertJsonPath('data.admin', null)->assertJsonStructure(['data' => ['csrf_token', 'metadata' => ['roles', 'features']]])->assertCookie('ballmate_admin_session');
    }

    public function test_admin_resources_require_an_independent_admin_login(): void
    {
        $player = new UserModel;
        $player->forceFill(['id' => 1, 'is_on' => 1]);
        $this->actingAs($player, 'web');
        foreach (['overview', 'users', 'content/post', 'content/comment', 'games', 'groups', 'reports', 'reports/1', 'accounts', 'roles', 'roles/1', 'audit-logs'] as $path) {
            $this->getJson('/api/admin/'.$path)->assertUnauthorized();
        }
        foreach (['users/1', 'content/post/1', 'games/1/cancel', 'groups/1', 'reports/1', 'accounts', 'roles', 'roles/1', 'auth/password'] as $path) {
            $this->postJson('/api/admin/'.$path, [])->assertUnauthorized();
        }
        $this->deleteJson('/api/admin/roles/1', [])->assertUnauthorized();
    }

    public function test_content_moderator_cannot_read_or_write_other_management_areas(): void
    {
        $this->admin('moderator');
        foreach (['users', 'games', 'groups', 'accounts', 'roles', 'audit-logs'] as $path) {
            $this->getJson('/api/admin/'.$path)->assertForbidden();
        }
        $this->postJson('/api/admin/roles', [])->assertForbidden();
        $this->postJson('/api/admin/roles/1', [])->assertForbidden();
        $this->deleteJson('/api/admin/roles/1', [])->assertForbidden();
        foreach (['users/1', 'games/1/cancel', 'groups/1', 'accounts'] as $path) {
            $this->postJson('/api/admin/'.$path, [])->assertForbidden();
        }
    }

    public function test_changed_auth_version_and_disabled_admins_are_logged_out(): void
    {
        $this->admin();
        $this->withSession(['admin_auth_version' => 9])->getJson('/api/admin/users')->assertUnauthorized();
        $this->getJson('/api/admin/auth/me')->assertJsonPath('data.admin', null);
        $this->admin();
        Auth::guard('admin')->user()->is_on = 0;
        $this->getJson('/api/admin/users')->assertUnauthorized();
    }

    public function test_invalid_filters_are_rejected_before_querying(): void
    {
        $this->admin();
        $this->getJson('/api/admin/reports?target_type=private&target_id=0&status=other&page=-1')->assertUnprocessable()->assertJsonValidationErrors(['target_type', 'target_id', 'status', 'page']);
        $this->getJson('/api/admin/audit-logs?target_type=private&target_id=0')->assertUnprocessable()->assertJsonValidationErrors(['target_type', 'target_id']);
    }

    public function test_admin_writes_require_reasons_versions_and_valid_passwords(): void
    {
        $this->admin();
        $this->postJson('/api/admin/content/post/1', ['is_hidden' => true])->assertUnprocessable()->assertJsonValidationErrors(['reason', 'control_version']);
        $this->postJson('/api/admin/reports/1', ['status' => 'pending'])->assertUnprocessable()->assertJsonValidationErrors(['status', 'resolution_note', 'updated_at']);
        $this->postJson('/api/admin/accounts', ['username' => '123', 'name' => '测试', 'role' => 'owner', 'is_on' => true, 'password' => 'short'])->assertUnprocessable()->assertJsonValidationErrors(['username', 'password', 'reason']);
    }

    public function test_login_validation_rate_limit_and_csrf_are_enforced(): void
    {
        for ($i = 0; $i < 8; $i++) {
            $this->postJson('/api/admin/auth/login', [])->assertUnprocessable();
        }
        $this->postJson('/api/admin/auth/login', [])->assertStatus(429);
        $this->app['env'] = 'local';
        $this->postJson('/api/admin/auth/login', [])->assertStatus(419);
    }

    public function test_roles_reject_unknown_and_reserved_permissions_before_writing(): void
    {
        $this->admin();
        $payload = ['code' => 'viewer', 'name' => '只读查看', 'description' => '', 'is_enabled' => true, 'permissions' => ['users', 'roles.edit'], 'reason' => '按职责分配'];
        $this->postJson('/api/admin/roles', $payload)->assertUnprocessable()->assertJsonValidationErrors(['permissions.1']);
        $payload['permissions'] = ['users', 'unknown.action'];
        $this->postJson('/api/admin/roles', $payload)->assertUnprocessable()->assertJsonValidationErrors(['permissions.1']);
        $this->postJson('/api/admin/roles/1', $payload)->assertUnprocessable()->assertJsonValidationErrors(['code', 'updated_at']);
        $this->deleteJson('/api/admin/roles/1', [])->assertUnprocessable()->assertJsonValidationErrors(['reason', 'updated_at']);
    }
}
