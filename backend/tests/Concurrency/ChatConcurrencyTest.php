<?php

namespace Tests\Concurrency;

use App\Modules\Chat\Logic\Api\ChatLogic;
use App\Modules\Chat\Model\ConversationModel;
use App\Modules\Chat\Model\MemberModel;
use App\Modules\Chat\Model\MessageModel;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\ProcessWorkflowTestCase;

final class ChatConcurrencyTest extends ProcessWorkflowTestCase
{
    protected function requiredFlag(): string
    {
        return 'BALLMATE_CONCURRENCY_TESTS';
    }

    private function runWorkers(array $operations): array
    {
        $processes = [];
        foreach ($operations as [$actor,$target,$action,$nonce]) {
            $process = new Process([PHP_BINARY, base_path('tests/Support/concurrent-chat-worker.php'), (string) $actor->id, (string) $target, $action, $nonce, $this->tag], base_path());
            $process->setTimeout(45);
            $process->start();
            $processes[] = $process;
        }
        $ids = [];
        try {
            foreach ($processes as $process) {
                $process->wait();
                self::assertTrue($process->isSuccessful(), $process->getErrorOutput());
                $ids[] = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR)['id'];
            }
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }
        }

        return $ids;
    }

    public function test_simultaneous_private_chat_creation_in_both_directions_reuses_one_conversation(): void
    {
        $this->fixture(2);
        $operations = [];
        for ($i = 0; $i < 12; $i++) {
            $operations[] = [$this->players[$i % 2], $this->players[1 - $i % 2]->id, 'direct', '-'];
        }
        $ids = $this->runWorkers($operations);
        self::assertCount(1, array_unique($ids));
        self::assertSame(2, MemberModel::where('conversation_id', $ids[0])->count());
    }

    public function test_concurrent_retries_of_one_message_persist_it_once(): void
    {
        $this->fixture(2);
        $this->asPlayer($this->players[0]);
        $conversation = ChatLogic::direct($this->players[1]->id);
        $nonce = (string) Str::uuid();
        $ids = $this->runWorkers(array_fill(0, 12, [$this->players[0], $conversation['id'], 'send', $nonce]));
        self::assertCount(1, array_unique($ids));
        self::assertSame(1, MessageModel::where('conversation_id', $conversation['id'])->count());
        self::assertSame($ids[0], ConversationModel::findOrFail($conversation['id'])->last_message_id);
    }

    public function test_concurrent_messages_keep_unique_order_and_the_latest_pointer(): void
    {
        $this->fixture(2);
        $this->asPlayer($this->players[0]);
        $conversation = ChatLogic::direct($this->players[1]->id);
        $operations = [];
        for ($i = 0; $i < 12; $i++) {
            $operations[] = [$this->players[$i % 2], $conversation['id'], 'send', (string) Str::uuid()];
        }
        $ids = $this->runWorkers($operations);
        self::assertCount(12, array_unique($ids));
        self::assertSame(12, MessageModel::where('conversation_id', $conversation['id'])->count());
        self::assertSame(max($ids), ConversationModel::findOrFail($conversation['id'])->last_message_id);
    }

    protected function tearDown(): void
    {
        try {
            if ($this->players && $this->tag) {
                $userIds = array_map(fn ($user) => $user->id, $this->players);
                $conversationIds = MemberModel::whereIn('user_id', $userIds)->pluck('conversation_id')->unique()->all();
                foreach ($conversationIds as $id) {
                    $members = MemberModel::where('conversation_id', $id)->pluck('user_id')->all();
                    if (array_diff($members, $userIds)) {
                        throw new \RuntimeException('Unexpected conversation members; cleanup stopped');
                    }
                    MessageModel::where('conversation_id', $id)->delete();
                    MemberModel::where('conversation_id', $id)->delete();
                    ConversationModel::whereKey($id)->delete();
                }
            }
        } finally {
            parent::tearDown();
        }
    }
}
