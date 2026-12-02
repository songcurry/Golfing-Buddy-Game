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
        foreach ($operations as $operation) {
            [$user, $action] = $operation;
            $p = new Process([PHP_BINARY, base_path('tests/Support/concurrent-roster-worker.php'), (string) $user->id, (string) $this->game->id, $action, $this->tag, json_encode($operation[2] ?? [], JSON_THROW_ON_ERROR)], base_path());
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
        self::assertSame(15, SignupModel::where('game_id', $this->game->id)->count());
    }

    private function editPayload(array $changes): array
    {
        return array_replace($this->game->fresh()->only(['title', 'city', 'court_name', 'address', 'format', 'intensity', 'capacity', 'estimated_fee_cents', 'starts_at', 'ends_at', 'signup_deadline', 'description', 'updated_at']), $changes);
    }

    public function test_capacity_edit_and_simultaneous_joins_keep_existing_waiters_ahead(): void
    {
        $this->fixture(10);
        foreach (array_slice($this->players, 0, 4) as $player) {
            $this->asPlayer($player);
            GameLogic::join($this->game->id);
        }
        $operations = [[$this->players[0], 'edit', $this->editPayload(['capacity' => 5])]];
        foreach (array_slice($this->players, 4) as $player) {
            $operations[] = [$player, 'join'];
        }
        $results = $this->runWorkers($operations);
        self::assertSame('edited', $results[0]['status']);
        self::assertSame(5, $this->game->fresh()->capacity);
        self::assertSame(5, SignupModel::where('game_id', $this->game->id)->where('status', 'confirmed')->count());
        foreach (array_slice($this->players, 2, 2) as $waiter) {
            self::assertSame('confirmed', SignupModel::where('game_id', $this->game->id)->where('user_id', $waiter->id)->value('status'));
        }
        self::assertSame(10, SignupModel::where('game_id', $this->game->id)->count());
    }

    public function test_simultaneous_edits_using_one_version_allow_only_one_writer(): void
    {
        $this->fixture(2);
        foreach ($this->players as $player) {
            $this->asPlayer($player);
            GameLogic::join($this->game->id);
        }
        $operations = [];
        for ($i = 0; $i < 8; $i++) {
            $operations[] = [$this->players[0], 'edit', $this->editPayload(['address' => "并发版本$i"])];
        }
        $results = $this->runWorkers($operations);
        self::assertCount(1, array_filter($results, fn ($result) => $result['status'] === 'edited'));
        self::assertCount(7, array_filter($results, fn ($result) => ($result['http_status'] ?? null) === 409));
        self::assertSame(2, OutboxEventModel::where('game_id', $this->game->id)->where('type', 'game_updated')->count());
    }
}
