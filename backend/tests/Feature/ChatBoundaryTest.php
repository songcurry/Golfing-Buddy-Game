<?php

namespace Tests\Feature;

use App\Model\UserModel;
use Tests\TestCase;

final class ChatBoundaryTest extends TestCase
{
    public function test_every_chat_route_requires_login(): void
    {
        foreach (['/api/chat/players?q=球友', '/api/chat/summary', '/api/chat/conversations', '/api/chat/conversations/1', '/api/chat/conversations/1/messages'] as $path) {
            $this->getJson($path)->assertUnauthorized();
        }
        foreach (['/api/chat/direct', '/api/chat/groups', '/api/chat/conversations/1/messages', '/api/chat/conversations/1/read', '/api/chat/conversations/1/members', '/api/chat/conversations/1/owner', '/api/chat/conversations/1/leave', '/api/chat/conversations/1/name'] as $path) {
            $this->postJson($path)->assertUnauthorized();
        }
        $this->deleteJson('/api/chat/conversations/1')->assertUnauthorized();
        $this->deleteJson('/api/chat/conversations/1/members/2')->assertUnauthorized();
    }

    public function test_invalid_chat_input_is_rejected_before_database_access(): void
    {
        $user = new UserModel;
        $user->id = 1;
        $this->actingAs($user);
        $this->postJson('/api/chat/direct', [])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->postJson('/api/chat/groups', ['name' => '', 'user_ids' => [2, 2]])->assertUnprocessable()->assertJsonValidationErrors(['name', 'user_ids.0']);
        $this->postJson('/api/chat/conversations/1/messages', ['body' => '   ', 'client_id' => 'bad'])->assertUnprocessable()->assertJsonValidationErrors(['body', 'client_id']);
        $this->getJson('/api/chat/players')->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->getJson('/api/chat/conversations/1/messages?after_id=1&before_id=2')->assertUnprocessable();
        $this->postJson('/api/chat/conversations/1/read', ['message_id' => -1])->assertUnprocessable();
    }

    public function test_chat_writes_keep_csrf_protection(): void
    {
        $this->app['env'] = 'local';
        $this->postJson('/api/chat/direct', ['user_id' => 2])->assertStatus(419);
    }

    public function test_message_send_rate_limit_is_independent_of_read_polling(): void
    {
        $user = new UserModel;
        $user->id = 1;
        $this->actingAs($user);
        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/api/chat/conversations/1/messages', [])->assertUnprocessable();
        }
        $this->postJson('/api/chat/conversations/1/messages', [])->assertStatus(429);
        $this->getJson('/api/chat/players')->assertUnprocessable();
    }
}
