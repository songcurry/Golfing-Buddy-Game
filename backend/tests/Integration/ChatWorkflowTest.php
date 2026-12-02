<?php

namespace Tests\Integration;

use App\Model\UserModel;
use App\Modules\Chat\Logic\Api\ChatLogic;
use App\Modules\Chat\Model\ConversationModel;
use App\Modules\Chat\Model\MemberModel;
use App\Modules\Chat\Model\MessageModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ChatWorkflowTest extends TestCase
{
    private bool $started = false;

    private array $players = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('BALLMATE_MYSQL_TESTS') !== '1') {
            $this->markTestSkipped('Requires MySQL and upgrade-chat.sql.');
        }
        if (config('database.connections.mysql.database') !== 'ballmate') {
            throw new \RuntimeException('Requires dedicated ballmate database.');
        }
        DB::beginTransaction();
        $this->started = true;
        for ($i = 0; $i < 4; $i++) {
            $this->players[] = $this->player();
        }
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

    private function player(): UserModel
    {
        $tag = bin2hex(random_bytes(6));

        return UserModel::create(['name' => '聊天'.$tag, 'email' => "chat-$tag@example.invalid", 'password' => 'unused-test-hash', 'position' => '不限']);
    }

    private function direct(): int
    {
        return $this->actingAs($this->players[0])->postJson('/api/chat/direct', ['user_id' => $this->players[1]->id])->assertOk()->json('data.id');
    }

    private function group(): int
    {
        return $this->actingAs($this->players[0])->postJson('/api/chat/groups', ['name' => '临时篮球群', 'user_ids' => [$this->players[1]->id]])->assertCreated()->json('data.id');
    }

    private function send(UserModel $user, int $id, string $body = '下次一起打球', ?string $nonce = null)
    {
        return $this->actingAs($user)->postJson("/api/chat/conversations/$id/messages", ['body' => $body, 'client_id' => $nonce ?? (string) Str::uuid()]);
    }

    public function test_direct_conversations_are_shared_in_both_directions_and_private(): void
    {
        $id = $this->direct();
        $this->actingAs($this->players[1])->postJson('/api/chat/direct', ['user_id' => $this->players[0]->id])->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('data.name', $this->players[0]->name)->assertJsonMissingPath('data.direct_key')->assertJsonMissingPath('data.members.0.user.email');
        self::assertSame(2, MemberModel::where('conversation_id', $id)->count());
        $this->actingAs($this->players[2])->getJson("/api/chat/conversations/$id")->assertNotFound();
        $this->getJson("/api/chat/conversations/$id/messages")->assertNotFound();
        $this->getJson('/api/chat/conversations')->assertJsonPath('meta.total', 0);
        $this->send($this->players[2], $id)->assertNotFound();
    }

    public function test_direct_targets_and_group_input_must_be_valid_active_players(): void
    {
        $self = $this->players[0];
        $this->actingAs($self)->postJson('/api/chat/direct', ['user_id' => $self->id])->assertUnprocessable();
        $this->postJson('/api/chat/direct', ['user_id' => 2147483647])->assertNotFound();
        $this->players[3]->is_on = 0;
        $this->players[3]->save();
        $this->postJson('/api/chat/direct', ['user_id' => $this->players[3]->id])->assertNotFound();
        $this->postJson('/api/chat/groups', ['name' => '无效群聊', 'user_ids' => [$self->id]])->assertUnprocessable();
        $this->postJson('/api/chat/groups', ['name' => '无效群聊', 'user_ids' => [$this->players[3]->id]])->assertUnprocessable();
    }

    public function test_message_retries_are_idempotent_and_sender_cannot_be_forged(): void
    {
        $id = $this->direct();
        $nonce = (string) Str::uuid();
        $message = $this->send($this->players[0], $id, '<script>纯文本消息</script>', $nonce)->assertOk()->assertJsonPath('data.is_mine', true)->assertJsonMissingPath('data.client_id')->assertJsonMissingPath('data.sender.email')->json('data.id');
        $this->send($this->players[0], $id, '<script>纯文本消息</script>', $nonce)->assertOk()->assertJsonPath('data.id', $message);
        $this->send($this->players[0], $id, '不同的正文', $nonce)->assertStatus(409);
        self::assertSame(1, MessageModel::where('conversation_id', $id)->count());
        $this->postJson("/api/chat/conversations/$id/messages", ['body' => '真实发送者', 'client_id' => (string) Str::uuid(), 'sender_id' => $this->players[2]->id])->assertOk()->assertJsonPath('data.sender_id', $this->players[0]->id);
    }

    public function test_unread_cursors_advance_monotonically_and_sending_does_not_mark_unseen_messages_read(): void
    {
        $id = $this->direct();
        $first = $this->send($this->players[0], $id, '第一条')->assertOk()->json('data.id');
        $second = $this->send($this->players[0], $id, '第二条')->assertOk()->json('data.id');
        $this->actingAs($this->players[1])->getJson('/api/chat/summary')->assertJsonPath('data.unread_count', 2);
        $this->send($this->players[1], $id, '我的回复')->assertOk();
        $this->getJson('/api/chat/summary')->assertJsonPath('data.unread_count', 2);
        $this->postJson("/api/chat/conversations/$id/read", ['message_id' => $second])->assertOk();
        $this->postJson("/api/chat/conversations/$id/read", ['message_id' => $first])->assertOk()->assertJsonPath('data.last_read_message_id', $second);
        $this->getJson('/api/chat/summary')->assertJsonPath('data.unread_count', 0);
        $another = $this->actingAs($this->players[0])->postJson('/api/chat/direct', ['user_id' => $this->players[2]->id])->assertOk()->json('data.id');
        $foreign = $this->send($this->players[0], $another, '另一会话')->assertOk()->json('data.id');
        $this->actingAs($this->players[1])->postJson("/api/chat/conversations/$id/read", ['message_id' => $foreign])->assertNotFound();
    }

    public function test_message_history_and_incremental_paging_use_stable_message_ids(): void
    {
        $id = $this->direct();
        $ids = [];
        for ($i = 0; $i < 35; $i++) {
            $ids[] = $this->send($this->players[$i % 2], $id, "消息$i")->assertOk()->json('data.id');
        }
        $response = $this->getJson("/api/chat/conversations/$id/messages")->assertOk()->assertJsonCount(30, 'data.messages')->assertJsonPath('data.has_older', true)->assertJsonPath('data.last_id', $ids[34]);
        self::assertSame(array_slice($ids, 5), array_column($response->json('data.messages'), 'id'));
        $older = $this->getJson("/api/chat/conversations/$id/messages?before_id={$ids[5]}")->assertJsonCount(5, 'data.messages')->assertJsonPath('data.has_older', false);
        self::assertSame(array_slice($ids, 0, 5), array_column($older->json('data.messages'), 'id'));
        $this->getJson("/api/chat/conversations/$id/messages?after_id={$ids[32]}")->assertJsonCount(2, 'data.messages')->assertJsonPath('data.has_more', false);
    }

    public function test_new_and_reinvited_members_cannot_see_messages_from_before_their_membership(): void
    {
        $id = $this->group();
        $old = $this->send($this->players[0], $id, '入群前的消息')->assertOk()->json('data.id');
        $this->actingAs($this->players[0])->postJson("/api/chat/conversations/$id/members", ['user_ids' => [$this->players[2]->id]])->assertOk();
        $this->actingAs($this->players[2])->getJson("/api/chat/conversations/$id")->assertJsonPath('data.last_message', null);
        $this->getJson("/api/chat/conversations/$id/messages")->assertJsonCount(0, 'data.messages');
        $this->getJson('/api/chat/summary')->assertJsonPath('data.unread_count', 0);
        $this->postJson("/api/chat/conversations/$id/read", ['message_id' => $old])->assertNotFound();
        $new = $this->send($this->players[1], $id, '欢迎加入')->assertOk()->json('data.id');
        $this->actingAs($this->players[2])->getJson("/api/chat/conversations/$id/messages?after_id=0")->assertJsonCount(1, 'data.messages')->assertJsonPath('data.messages.0.id', $new);
        $this->getJson('/api/chat/summary')->assertJsonPath('data.unread_count', 1);
        $this->postJson("/api/chat/conversations/$id/leave")->assertOk();
        $this->getJson("/api/chat/conversations/$id/messages")->assertNotFound();
        $this->send($this->players[2], $id)->assertNotFound();
        $this->send($this->players[1], $id, '退出期间')->assertOk();
        $this->actingAs($this->players[0])->postJson("/api/chat/conversations/$id/members", ['user_ids' => [$this->players[2]->id]])->assertOk();
        $this->actingAs($this->players[2])->getJson("/api/chat/conversations/$id/messages")->assertJsonCount(0, 'data.messages');
        self::assertSame(1, MemberModel::where('conversation_id', $id)->where('user_id', $this->players[2]->id)->count());
    }

    public function test_only_group_owner_can_manage_members_and_ownership_can_be_transferred(): void
    {
        $id = $this->group();
        $second = $this->players[1]->id;
        $this->actingAs($this->players[1]);
        foreach (['members' => ['user_ids' => [$this->players[2]->id]], 'owner' => ['user_id' => $second], 'name' => ['name' => '被越权的名称']] as $path => $payload) {
            $this->postJson("/api/chat/conversations/$id/$path", $payload)->assertForbidden();
        }
        $this->deleteJson("/api/chat/conversations/$id/members/{$this->players[0]->id}")->assertForbidden();
        $this->deleteJson("/api/chat/conversations/$id")->assertForbidden();
        $this->actingAs($this->players[0])->postJson("/api/chat/conversations/$id/leave")->assertUnprocessable();
        $this->deleteJson("/api/chat/conversations/$id/members/{$this->players[0]->id}")->assertUnprocessable();
        $this->postJson("/api/chat/conversations/$id/name", ['name' => '新的篮球群'])->assertOk()->assertJsonPath('data.name', '新的篮球群');
        $this->postJson("/api/chat/conversations/$id/owner", ['user_id' => $this->players[2]->id])->assertUnprocessable();
        $this->postJson("/api/chat/conversations/$id/owner", ['user_id' => $second])->assertOk()->assertJsonPath('data.is_owner', false);
        $this->postJson("/api/chat/conversations/$id/leave")->assertOk();
        $this->actingAs($this->players[1])->deleteJson("/api/chat/conversations/$id")->assertOk();
        $this->getJson("/api/chat/conversations/$id")->assertNotFound();
        $this->getJson('/api/chat/conversations')->assertJsonPath('meta.total', 0);
        $this->send($this->players[1], $id)->assertNotFound();
    }

    public function test_group_capacity_and_repeated_invites_do_not_duplicate_members(): void
    {
        $others = [];
        for ($i = 0; $i < 49; $i++) {
            $others[] = $this->player()->id;
        }
        $id = $this->actingAs($this->players[0])->postJson('/api/chat/groups', ['name' => '五十人篮球群', 'user_ids' => $others])->assertCreated()->json('data.id');
        $this->postJson("/api/chat/conversations/$id/members", ['user_ids' => [$others[0]]])->assertOk()->assertJsonPath('data.member_count', 50);
        $this->postJson("/api/chat/conversations/$id/members", ['user_ids' => [$this->players[1]->id]])->assertUnprocessable();
        $this->deleteJson("/api/chat/conversations/$id/members/{$others[0]}")->assertOk();
        $this->postJson("/api/chat/conversations/$id/members", ['user_ids' => [$this->players[1]->id]])->assertOk()->assertJsonPath('data.member_count', 50);
        self::assertSame(50, MemberModel::where('conversation_id', $id)->where('is_on', 1)->count());
    }

    public function test_player_search_and_private_chat_operations_only_return_public_identity(): void
    {
        $this->actingAs($this->players[0])->getJson('/api/chat/players?q='.urlencode($this->players[1]->name))->assertOk()->assertJsonPath('data.0.id', $this->players[1]->id)->assertJsonMissingPath('data.0.email')->assertJsonMissingPath('data.0.password');
        $id = $this->direct();
        $this->postJson("/api/chat/conversations/$id/name", ['name' => '不能修改私聊'])->assertUnprocessable();
        $this->postJson("/api/chat/conversations/$id/leave")->assertUnprocessable();
        $this->deleteJson("/api/chat/conversations/$id")->assertUnprocessable();
    }

    public function test_message_and_last_message_pointer_roll_back_together(): void
    {
        $id = $this->direct();
        try {
            DB::transaction(function () use ($id) {
                ChatLogic::send(['body' => '待回滚消息', 'client_id' => (string) Str::uuid()],$id);
                throw new \RuntimeException('rollback chat');
            });
        } catch (\RuntimeException $error) {
            self::assertSame('rollback chat',$error->getMessage());
        }
        self::assertSame(0,MessageModel::where('conversation_id',$id)->count());
        self::assertSame(0,ConversationModel::findOrFail($id)->last_message_id);
    }
}
