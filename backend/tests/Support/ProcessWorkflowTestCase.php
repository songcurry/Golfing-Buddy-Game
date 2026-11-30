<?php

namespace Tests\Support;

use App\Model\GameLineupModel;
use App\Model\GameModel;
use App\Model\InboxNotificationModel;
use App\Model\OutboxEventModel;
use App\Model\PlayerProfileModel;
use App\Model\SignupModel;
use App\Model\UserModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

abstract class ProcessWorkflowTestCase extends TestCase
{
    protected string $tag = '';

    protected array $players = [];

    protected ?GameModel $game = null;

    abstract protected function requiredFlag(): string;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv($this->requiredFlag()) !== '1') {
            $this->markTestSkipped('Opt-in process verification.');
        }
        if (config('database.connections.mysql.database') !== 'ballmate') {
            throw new \RuntimeException('Requires dedicated ballmate database.');
        }
        $this->tag = bin2hex(random_bytes(6));
    }

    protected function fixture(int $count, int $capacity = 2): void
    {
        $hash = Hash::make('test-only-password');
        for ($i = 0; $i < $count; $i++) {
            $this->players[] = UserModel::create(['name' => '进程验证球友', 'email' => "process-{$this->tag}-$i@example.invalid", 'password' => $hash, 'position' => '不限']);
        }
        $now = get_msectime();
        $this->game = GameModel::create(['organizer_id' => $this->players[0]->id, 'title' => "process-{$this->tag}", 'city' => '自动化验证', 'court_name' => '测试球场', 'address' => '测试地址', 'format' => 'full', 'intensity' => 'regular', 'capacity' => $capacity, 'estimated_fee_cents' => 0, 'actual_cost_cents' => 0, 'description' => '临时进程验证数据，完成后自动清理', 'starts_at' => $now + 3600000, 'ends_at' => $now + 7200000, 'signup_deadline' => $now + 3000000, 'status' => 'open']);
    }

    protected function asPlayer(UserModel $user): void
    {
        $this->app['request']->setUserResolver(fn ($guard = null) => $user);
    }

    protected function tearDown(): void
    {
        try {
            // Only generated rows with this nonce are removed; no existing user data is touched.
            if ($this->tag && $this->game && $this->game->title === "process-{$this->tag}") {
                DB::transaction(function () {
                    $id = $this->game->id;
                    InboxNotificationModel::where('game_id', $id)->delete();
                    OutboxEventModel::where('game_id', $id)->delete();
                    GameLineupModel::where('game_id', $id)->delete();
                    SignupModel::where('game_id', $id)->delete();
                    GameModel::whereKey($id)->where('title', "process-{$this->tag}")->delete();
                });
            }
            if ($this->players) {
                $ids = array_map(fn ($u) => $u->id, $this->players);
                PlayerProfileModel::whereIn('user_id', $ids)->delete();
                UserModel::whereIn('id', $ids)->where('email', 'like', "process-{$this->tag}-%")->delete();
            }
        } finally {
            parent::tearDown();
        }
    }
}
