<?php

namespace Tests\Integration;

use App\Model\Admin\AdminAccountModel;
use App\Model\Admin\AuditLogModel;
use App\Model\Admin\ReportModel;
use App\Model\GameModel;
use App\Model\OutboxEventModel;
use App\Model\SignupModel;
use App\Model\UserModel;
use App\Modules\Chat\Model\ConversationModel;
use App\Modules\Chat\Model\MemberModel;
use App\Modules\Community\Model\CommentModel;
use App\Modules\Community\Model\PostModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class AdminWorkflowTest extends TestCase
{
    private bool $started = false;

    private AdminAccountModel $admin;

    private UserModel $player;

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('BALLMATE_MYSQL_TESTS') !== '1') {
            $this->markTestSkipped('Requires local MySQL and upgrade-admin.sql.');
        }
        if (config('database.connections.mysql.database') !== 'ballmate') {
            throw new \RuntimeException('Requires dedicated ballmate database.');
        }
        DB::beginTransaction();
        $this->started = true;
        config(['hashing.bcrypt.rounds' => 4]);
        $this->tag = bin2hex(random_bytes(6));
        $this->admin = $this->account();
        $this->player = UserModel::create(['name' => '后台验证球友', 'email' => "admin-{$this->tag}@example.invalid", 'password' => Hash::make('player-test-password'), 'position' => '不限']);
        $this->asAdmin();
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

    private function account(string $role = 'owner'): AdminAccountModel
    {
        return AdminAccountModel::create(['username' => 'test_'.bin2hex(random_bytes(6)), 'name' => '后台验证管理员', 'password' => Hash::make('admin-test-password'), 'role' => $role, 'auth_version' => get_msectime(), 'last_login_at' => 0]);
    }

    private function asAdmin(?AdminAccountModel $admin = null): void
    {
        $admin ??= $this->admin;
        $this->actingAs($admin, 'admin')->withSession(['admin_auth_version' => $admin->auth_version]);
        Auth::shouldUse('web');
    }

    private function fixturePost(): PostModel
    {
        return PostModel::create(['user_id' => $this->player->id, 'title' => "后台验证-{$this->tag}", 'category' => 'daily', 'content' => '后台审核验证内容', 'images_json' => [], 'city' => '', 'court_name' => '', 'address' => '', 'latitude' => null, 'longitude' => null]);
    }

    private function game(): GameModel
    {
        $now = get_msectime();

        return GameModel::create(['organizer_id' => $this->player->id, 'title' => "后台球局-{$this->tag}", 'city' => '自动化验证', 'court_name' => '测试球场', 'address' => '测试地址', 'format' => 'full', 'intensity' => 'regular', 'capacity' => 2, 'estimated_fee_cents' => 0, 'actual_cost_cents' => 0, 'description' => '', 'starts_at' => $now + 3600000, 'ends_at' => $now + 7200000, 'signup_deadline' => $now + 3000000, 'status' => 'open']);
    }

    public function test_login_uses_admin_credentials_and_never_returns_password_or_session_version(): void
    {
        Auth::guard('admin')->forgetUser();
        $this->postJson('/api/admin/auth/login', ['username' => $this->player->email, 'password' => 'player-test-password'])->assertUnprocessable();
        $this->postJson('/api/admin/auth/login', ['username' => $this->admin->username, 'password' => 'wrong-password'])->assertUnauthorized();
        $this->postJson('/api/admin/auth/login', ['username' => strtoupper($this->admin->username), 'password' => 'admin-test-password'])->assertOk()->assertJsonPath('data.admin.id', $this->admin->id)->assertJsonMissingPath('data.admin.password')->assertJsonMissingPath('data.admin.auth_version')->assertCookie('ballmate_admin_session');
        $this->getJson('/api/admin/auth/me')->assertJsonPath('data.admin.id', $this->admin->id);
        $this->getJson('/api/me')->assertJsonPath('data.user', null);
        self::assertTrue(AuditLogModel::where('admin_id', $this->admin->id)->where('action', 'admin.login')->exists());
    }

    public function test_account_creation_normalizes_username_hashes_password_and_records_no_secrets(): void
    {
        $payload = ['username' => 'Test_'.$this->tag, 'name' => '新内容管理员', 'role' => 'moderator', 'is_on' => false, 'password' => 'new-admin-password', 'password_confirmation' => 'new-admin-password', 'reason' => '创建审核账号'];
        $id = $this->postJson('/api/admin/accounts', $payload)->assertCreated()->assertJsonPath('data.is_on', 0)->assertJsonMissingPath('data.password')->json('data.id');
        $account = AdminAccountModel::findOrFail($id);
        self::assertSame(strtolower($payload['username']), $account->username);
        self::assertTrue(Hash::check($payload['password'], $account->password));
        $log = AuditLogModel::where('target_type', 'admin')->where('target_id', $id)->where('action', 'admin.create')->firstOrFail();
        self::assertStringNotContainsString($payload['password'], json_encode($log->toArray()));
        $this->postJson('/api/admin/accounts', $payload)->assertStatus(422);
    }

    public function test_account_changes_invalidate_old_sessions_and_reject_stale_edits(): void
    {
        $other = $this->account('admin');
        $version = $other->auth_version;
        $payload = ['username' => $other->username, 'name' => '修改后的管理员', 'role' => 'moderator', 'is_on' => true, 'reason' => '调整职责权限', 'updated_at' => $other->updated_at];
        $this->postJson("/api/admin/accounts/{$other->id}", $payload)->assertOk();
        $this->postJson("/api/admin/accounts/{$other->id}", $payload)->assertStatus(409);
        self::assertGreaterThan($version, $other->fresh()->auth_version);
        $this->actingAs($other->fresh(), 'admin')->withSession(['admin_auth_version' => $version]);
        Auth::shouldUse('web');
        $this->getJson('/api/admin/reports')->assertUnauthorized();
    }

    public function test_admin_cannot_disable_demote_or_reset_own_password_in_account_editor(): void
    {
        $payload = ['username' => $this->admin->username, 'name' => $this->admin->name, 'role' => 'owner', 'is_on' => true, 'reason' => '本人账号验证', 'updated_at' => $this->admin->updated_at];
        foreach ([['role' => 'admin'], ['is_on' => false], ['password' => 'another-password', 'password_confirmation' => 'another-password']] as $change) {
            $this->postJson("/api/admin/accounts/{$this->admin->id}", array_replace($payload, $change))->assertUnprocessable();
        }
        self::assertSame('owner', $this->admin->fresh()->role);
        self::assertSame(1, $this->admin->fresh()->is_on);
    }

    public function test_user_feature_restrictions_and_suspension_are_enforced_by_player_api(): void
    {
        $id = $this->player->id;
        $row = $this->getJson("/api/admin/users/$id")->assertOk()->json('data');
        $payload = ['name' => '调整后的昵称', 'position' => '中锋', 'is_suspended' => false, 'denied_features' => ['post_publish', 'chat_send'], 'reason' => '限制违规发布', 'updated_at' => $row['updated_at'], 'access_version' => $row['access_version']];
        $updated = $this->postJson("/api/admin/users/$id", $payload)->assertOk()->assertJsonPath('data.name', '调整后的昵称')->json('data');
        $this->postJson("/api/admin/users/$id", $payload)->assertStatus(409);
        $this->actingAs($this->player->fresh(), 'web')->postJson('/api/community/posts', [])->assertForbidden();
        $this->getJson('/api/me')->assertOk()->assertJsonMissing(['post_publish']);
        $this->asAdmin();
        $this->postJson("/api/admin/users/$id", array_replace($payload, ['is_suspended' => true, 'updated_at' => $updated['updated_at'], 'access_version' => $updated['access_version']]))->assertOk();
        $this->actingAs($this->player->fresh(), 'web')->getJson('/api/me')->assertUnauthorized();
        self::assertTrue(AuditLogModel::where('target_type', 'user')->where('target_id', $id)->where('action', 'user.access')->exists());
    }

    public function test_hidden_post_and_photos_are_inaccessible_to_players_but_restorable_by_admin(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('community/admin-test.png', 'test-image');
        $post = $this->fixturePost();
        $post->images_json = [['file' => 'admin-test.png', 'width' => 100, 'height' => 100]];
        $post->save();
        $id = $post->id;
        $payload = ['is_hidden' => true, 'reason' => '核实内容违规', 'control_version' => 0];
        $hidden = $this->postJson("/api/admin/content/post/$id", $payload)->assertOk()->assertJsonPath('data.is_hidden', true)->json('data');
        $this->postJson("/api/admin/content/post/$id", $payload)->assertStatus(409);
        $this->getJson("/api/community/posts/$id")->assertNotFound();
        $this->get("/api/community/posts/$id/images/0")->assertNotFound();
        $this->get("/api/admin/posts/$id/images/0")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson("/api/admin/content/post/$id")->assertOk()->assertJsonPath('data.is_hidden', true)->assertJsonMissingPath('data.images_json');
        $this->postJson("/api/admin/content/post/$id", ['is_hidden' => false, 'reason' => '复核后恢复展示', 'control_version' => $hidden['control_version']])->assertOk();
        $this->getJson("/api/community/posts/$id")->assertOk();
        self::assertSame(2, AuditLogModel::where('target_type', 'post')->where('target_id', $id)->count());
    }

    public function test_comment_moderation_updates_public_list_and_count(): void
    {
        $post = $this->fixturePost();
        $comment = CommentModel::create(['post_id' => $post->id, 'user_id' => $this->player->id, 'content' => '待审核评论']);
        $this->postJson("/api/admin/content/comment/{$comment->id}", ['is_hidden' => true, 'reason' => '评论违反规则', 'control_version' => 0])->assertOk();
        $this->getJson("/api/community/posts/{$post->id}")->assertOk()->assertJsonPath('data.comments_count', 0);
        $this->getJson("/api/community/posts/{$post->id}/comments")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/admin/content/comment/{$comment->id}")->assertOk()->assertJsonPath('data.content', '待审核评论');
    }

    public function test_disabled_group_preserves_members_and_blocks_messages_until_restored(): void
    {
        $group = ConversationModel::create(['type' => 'group', 'name' => '后台验证群', 'owner_id' => $this->player->id, 'direct_key' => '', 'last_message_id' => 0, 'last_activity_at' => get_msectime()]);
        MemberModel::create(['conversation_id' => $group->id, 'user_id' => $this->player->id, 'joined_after_message_id' => 0, 'last_read_message_id' => 0, 'joined_at' => get_msectime()]);
        $hidden = $this->postJson("/api/admin/groups/{$group->id}", ['is_hidden' => true, 'reason' => '停用违规群聊', 'control_version' => 0])->assertOk()->json('data');
        $this->getJson("/api/admin/groups/{$group->id}")->assertOk()->assertJsonCount(1, 'data.members')->assertJsonMissingPath('data.messages');
        $this->actingAs($this->player, 'web')->getJson("/api/chat/conversations/{$group->id}/messages")->assertNotFound();
        $this->postJson("/api/chat/conversations/{$group->id}/messages", ['body' => '被停用群聊的消息', 'client_id' => 'a9539f89-9861-4ae3-8416-a307f6a5d0b9'])->assertNotFound();
        $this->asAdmin();
        $this->postJson("/api/admin/groups/{$group->id}", ['is_hidden' => false, 'reason' => '复核恢复群聊', 'control_version' => $hidden['control_version']])->assertOk();
        $this->actingAs($this->player, 'web')->getJson("/api/chat/conversations/{$group->id}/messages")->assertOk();
    }

    public function test_game_cancellation_changes_roster_and_records_notification_atomically(): void
    {
        $game = $this->game();
        SignupModel::create(['game_id' => $game->id, 'user_id' => $this->player->id, 'status' => 'confirmed', 'checked_in_at' => 0, 'queued_at' => get_msectime()]);
        $payload = ['reason' => '核实场地不可用', 'updated_at' => $game->updated_at];
        $this->postJson("/api/admin/games/{$game->id}/cancel", $payload)->assertOk();
        self::assertSame('cancelled', $game->fresh()->status);
        self::assertSame('cancelled', SignupModel::where('game_id', $game->id)->firstOrFail()->status);
        self::assertTrue(OutboxEventModel::where('game_id', $game->id)->exists());
        $this->postJson("/api/admin/games/{$game->id}/cancel", $payload)->assertStatus(409);
        self::assertSame(1, AuditLogModel::where('target_type', 'game')->where('target_id', $game->id)->count());
    }

    public function test_report_deduplication_detail_filters_and_resolution_conflicts(): void
    {
        $post = $this->fixturePost();
        $this->actingAs($this->player, 'web');
        $payload = ['target_type' => 'post', 'target_id' => $post->id, 'reason' => '帖子涉嫌不实信息'];
        $id = $this->postJson('/api/reports', $payload)->assertOk()->assertJsonPath('data.duplicate', false)->json('data.id');
        $this->postJson('/api/reports', $payload)->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('data.duplicate', true);
        $this->asAdmin();
        $row = $this->getJson("/api/admin/reports/$id")->assertOk()->assertJsonPath('data.reporter.id', $this->player->id)->assertJsonMissingPath('data.reporter.email')->json('data');
        $this->getJson("/api/admin/reports?target_type=post&target_id={$post->id}&q=不实")->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
        $resolution = ['status' => 'resolved', 'resolution_note' => '已核实并完成内容处理', 'updated_at' => $row['updated_at']];
        $this->postJson("/api/admin/reports/$id", $resolution)->assertOk();
        $this->postJson("/api/admin/reports/$id", $resolution)->assertStatus(409);
        $this->getJson("/api/admin/reports/$id")->assertJsonPath('data.status', 'resolved');
        self::assertSame(1, AuditLogModel::where('target_type', 'report')->where('target_id', $id)->count());
    }

    public function test_deleted_report_target_does_not_prevent_reviewing_report_history(): void
    {
        $post = $this->fixturePost();
        $report = ReportModel::create(['user_id' => $this->player->id, 'target_type' => 'post', 'target_id' => $post->id, 'reason' => '已经删除的被举报帖子', 'status' => 'pending', 'admin_id' => 0, 'resolution_note' => '', 'resolved_at' => 0]);
        $post->is_on = 0;
        $post->save();
        $this->getJson("/api/admin/content/post/{$post->id}")->assertNotFound();
        $this->getJson("/api/admin/reports/{$report->id}")->assertOk();
        $this->postJson("/api/admin/reports/{$report->id}", ['status' => 'dismissed', 'resolution_note' => '原内容已由作者删除，留档核实', 'updated_at' => $report->updated_at])->assertOk();
    }

    public function test_overview_respects_audit_permission_and_audit_filters_are_exact(): void
    {
        AuditLogModel::create(['admin_id' => $this->admin->id, 'admin_name' => $this->admin->name, 'action' => 'content.hide', 'target_type' => 'post', 'target_id' => $this->player->id, 'reason' => '验证精确过滤', 'before_json' => [], 'after_json' => []]);
        AuditLogModel::create(['admin_id' => $this->admin->id, 'admin_name' => $this->admin->name, 'action' => 'content.hide', 'target_type' => 'comment', 'target_id' => $this->player->id, 'reason' => '验证精确过滤', 'before_json' => [], 'after_json' => []]);
        $this->getJson("/api/admin/audit-logs?action=content.hide&target_type=post&target_id={$this->player->id}&q=验证精确过滤")->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.target_type', 'post');
        $this->asAdmin($this->account('moderator'));
        $this->getJson('/api/admin/overview')->assertOk()->assertJsonCount(0, 'data.recent_logs');
        $this->getJson('/api/admin/audit-logs')->assertForbidden();
    }

    public function test_password_change_verifies_current_password_and_revokes_existing_session(): void
    {
        $payload = ['current_password' => 'wrong-password', 'password' => 'changed-admin-password', 'password_confirmation' => 'changed-admin-password'];
        $this->postJson('/api/admin/auth/password', $payload)->assertUnprocessable();
        $version = $this->admin->auth_version;
        $this->postJson('/api/admin/auth/password', array_replace($payload, ['current_password' => 'admin-test-password']))->assertOk();
        $this->getJson('/api/admin/auth/me')->assertJsonPath('data.admin', null);
        self::assertGreaterThan($version, $this->admin->fresh()->auth_version);
        self::assertTrue(Hash::check($payload['password'], $this->admin->fresh()->password));
    }
}
