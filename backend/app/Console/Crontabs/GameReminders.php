<?php

namespace App\Console\Crontabs;

use App\Logic\Api\OutboxLogic;
use Illuminate\Console\Command;

class GameReminders extends Command
{
    protected $signature = 'ballmate:game-reminders';

    protected $description = '为即将开打的正式球友登记提醒';

    public function handle(): int
    {
        OutboxLogic::reminders();
        $this->info('Reminders checked.');

        return self::SUCCESS;
    }
}
