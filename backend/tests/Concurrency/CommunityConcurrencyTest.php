<?php

namespace Tests\Concurrency;

use App\Modules\Community\Model\CommentModel;
use App\Modules\Community\Model\PostModel;
use App\Modules\Community\Model\ReactionModel;
use Symfony\Component\Process\Process;
use Tests\Support\ProcessWorkflowTestCase;

final class CommunityConcurrencyTest extends ProcessWorkflowTestCase
{
    private ?PostModel $post = null;

    protected function requiredFlag(): string
    {
        return 'BALLMATE_CONCURRENCY_TESTS';
    }

    private function communityFixture(int $players): void
    {
        $this->fixture($players);
        $this->post = PostModel::create(['user_id' => $this->players[0]->id, 'title' => "process-{$this->tag}", 'category' => 'daily', 'content' => '临时并发验证帖子', 'images_json' => [], 'city' => '并发验证', 'court_name' => '', 'address' => '']);
    }

    private function runWorkers(array $operations): void
    {
        $processes = [];
        foreach ($operations as [$user, $type]) {
            $process = new Process([PHP_BINARY, base_path('tests/Support/concurrent-community-worker.php'), (string) $user->id, (string) $this->post->id, $type, $this->tag], base_path());
            $process->setTimeout(45);
            $process->start();
            $processes[] = $process;
        }
        try {
            foreach ($processes as $process) {
                $process->wait();
                self::assertTrue($process->isSuccessful(), $process->getErrorOutput());
            }
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }
        }
    }

    public function test_duplicate_concurrent_likes_and_saves_reuse_one_record_each(): void
    {
        $this->communityFixture(1);
        $operations = [];
        for ($i = 0; $i < 12; $i++) {
            $operations[] = [$this->players[0], $i % 2 ? 'like' : 'favorite'];
        }
        $this->runWorkers($operations);
        self::assertSame(1, $this->post->likes()->count());
        self::assertSame(1, $this->post->favorites()->count());
        self::assertSame(2, ReactionModel::where('post_id', $this->post->id)->count());
    }

    public function test_different_players_concurrently_like_without_losing_counts(): void
    {
        $this->communityFixture(12);
        $this->runWorkers(array_map(fn ($user) => [$user, 'like'], $this->players));
        self::assertSame(12, $this->post->likes()->count());
        self::assertSame(0, $this->post->favorites()->count());
        self::assertSame(12, ReactionModel::where('post_id', $this->post->id)->distinct()->count('user_id'));
    }

    protected function tearDown(): void
    {
        try {
            if ($this->post && $this->post->title === "process-{$this->tag}") {
                ReactionModel::where('post_id', $this->post->id)->delete();
                CommentModel::where('post_id', $this->post->id)->delete();
                PostModel::whereKey($this->post->id)->where('title', "process-{$this->tag}")->delete();
            }
        } finally {
            parent::tearDown();
        }
    }
}
