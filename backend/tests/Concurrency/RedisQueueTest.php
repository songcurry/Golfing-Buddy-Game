<?php

namespace Tests\Concurrency;

use App\Enums\OutboxStatus;
use App\Jobs\DeliverInboxNotificationJob;
use App\Logic\Api\GameLogic;
use App\Logic\Api\OutboxLogic;
use App\Model\InboxNotificationModel;
use App\Model\OutboxEventModel;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\Process\Process;
use Tests\Support\ProcessWorkflowTestCase;

final class RedisQueueTest extends ProcessWorkflowTestCase
{
    protected function requiredFlag(): string
    {
        return 'BALLMATE_REDIS_TESTS';
    }

    public function test_real_redis_worker_consumes_duplicate_jobs_once(): void
    {
        config(['queue.default' => 'redis']);
        Redis::ping();
        $this->fixture(1);
        $this->asPlayer($this->players[0]);
        GameLogic::join($this->game->id);
        $event = OutboxEventModel::where('game_id', $this->game->id)->firstOrFail();
        self::assertSame(1, OutboxLogic::pump(100, $this->game->id));
        DeliverInboxNotificationJob::dispatch($event->id);
        $p = new Process([PHP_BINARY, 'artisan', 'queue:work', 'redis', '--queue=ballmate_notifications', '--stop-when-empty', '--sleep=1', '--tries=3', '--timeout=45'], base_path());
        $p->setTimeout(60);
        $p->run();
        self::assertTrue($p->isSuccessful(), $p->getErrorOutput().$p->getOutput());
        self::assertSame(OutboxStatus::DELIVERED, $event->fresh()->status);
        self::assertSame(1, $event->fresh()->attempts);
        self::assertSame(1, InboxNotificationModel::where('outbox_id', $event->id)->count());
    }
}
