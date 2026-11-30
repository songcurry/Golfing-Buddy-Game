<?php

namespace Tests\Concurrency;

use App\Logic\Api\GameLogic;
use App\Model\OutboxEventModel;
use App\Model\SignupModel;
use Symfony\Component\Process\Process;
use Tests\Support\ProcessWorkflowTestCase;

final class MySqlConcurrencyTest extends ProcessWorkflowTestCase
{
    protected function requiredFlag(): string
    {
        return 'BALLMATE_CONCURRENCY_TESTS';
    }

    private function runWorkers(array $operations): array
    {
        $processes = [];
        $started = microtime(true);
        foreach ($operations as [$user,$action]) {
            $p = new Process([PHP_BINARY, base_path('tests/Support/concurrent-roster-worker.php'), (string) $user->id, (string) $this->game->id, $action, $this->tag], base_path());
            $p->setTimeout(45);
            $p->start();
            $processes[] = $p;
        }
        $results = [];
        try {
            foreach ($processes as $p) {
                $p->wait();
                self::assertTrue($p->isSuccessful(), $p->getErrorOutput());
                $results[] = json_decode($p->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            }
        } finally {
            foreach ($processes as $p) {
                if ($p->isRunning()) {
                    $p->stop(1);
                }
            }
        }
        fwrite(STDERR, sprintf("\n%d parallel processes: %.3fs\n", count($processes), microtime(true) - $started));

        return $results;
    }

    public function test_twenty_processes_compete_for_two_places(): void
    {
        $this->fixture(20);
        $results = $this->runWorkers(array_map(fn ($u) => [$u, 'join'], $this->players));
        self::assertCount(2, array_filter($results, fn ($r) => $r['status'] === 'confirmed'));
        self::assertSame(2, SignupModel::where('game_id', $this->game->id)->where('status', 'confirmed')->count());
        self::assertSame(18, SignupModel::where('game_id', $this->game->id)->where('status', 'waitlisted')->count());
        self::assertSame(20, OutboxEventModel::where('game_id', $this->game->id)->count());
    }

    public function test_duplicate_requests_from_one_user_create_one_signup_and_one_event(): void
    {
        $this->fixture(1);
        $this->runWorkers(array_fill(0, 12, [$this->players[0], 'join']));
        self::assertSame(1, SignupModel::where('game_id', $this->game->id)->count());
        self::assertSame(1, OutboxEventModel::where('game_id', $this->game->id)->count());
    }

    public function test_exits_and_new_joins_preserve_capacity_and_promote_the_existing_waiter(): void
    {
        $this->fixture(15);
        foreach (array_slice($this->players, 0, 3) as $p) {
            $this->asPlayer($p);
            GameLogic::join($this->game->id);
        }
        $ops = [[$this->players[0], 'leave'], [$this->players[1], 'leave']];
        foreach (array_slice($this->players, 3) as $p) {
            $ops[] = [$p, 'join'];
        }
        $this->runWorkers($ops);
        self::assertSame(2, SignupModel::where('game_id', $this->game->id)->where('status', 'confirmed')->count());
        self::assertSame('confirmed', SignupModel::where('game_id', $this->game->id)->where('user_id', $this->players[2]->id)->value('status'));
        self::assertSame(15,SignupModel::where('game_id',$this->game->id)->count());
    }
}
