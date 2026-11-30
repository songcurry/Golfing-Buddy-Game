<?php

namespace App\Jobs;

use App\Logic\Api\OutboxLogic;
use App\Logic\QueueKeyLogic;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class DeliverInboxNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 45;

    public array $backoff = [5, 15, 60];

    public function __construct(public readonly int $eventId)
    {
        $this->onQueue(QueueKeyLogic::NOTIFICATION_JOB_KEY);
    }

    public function handle(): void
    {
        OutboxLogic::deliver($this->eventId);
    }
}
