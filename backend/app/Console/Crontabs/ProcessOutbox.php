<?php

namespace App\Console\Crontabs;

use App\Logic\Api\OutboxLogic;
use Illuminate\Console\Command;

class ProcessOutbox extends Command
{
    protected $signature = 'ballmate:process-outbox {--limit=100} {--game-id=}';

    protected $description = '扫描事务消息并投递到通知队列';

    public function handle(): int
    {
        $limit = (int) $this->option('limit');
        if ($limit < 1 || $limit > 1000) {
            $this->error('limit must be between 1 and 1000');

            return self::FAILURE;
        }
        $gameId = $this->option('game-id');
        if ($gameId !== null && (! ctype_digit((string) $gameId) || (int) $gameId < 1)) {
            $this->error('Invalid game-id');

            return self::FAILURE;
        }
        $this->info('Dispatched '.OutboxLogic::pump($limit, $gameId === null ? null : (int) $gameId).' events.');

        return self::SUCCESS;
    }
}
