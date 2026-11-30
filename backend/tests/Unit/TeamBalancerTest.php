<?php

namespace Tests\Unit;

use App\Domain\TeamBalancer;
use App\Exceptions\ApiException;
use PHPUnit\Framework\TestCase;

final class TeamBalancerTest extends TestCase
{
    private function players(int $count): array
    {
        return array_map(fn ($id) => ['user_id' => $id, 'name' => "球友$id", 'position' => ['控球后卫', '得分后卫', '小前锋', '大前锋', '中锋'][$id % 5], 'height_cm' => 165 + $id * 2, 'skill_level' => ($id % 5) + 1, 'jersey_number' => (string) $id], range(1, $count));
    }

    public function test_every_player_is_assigned_once_to_equal_sized_teams(): void
    {
        foreach ([2, 4, 10, 20] as $count) {
            $result = TeamBalancer::balance($this->players($count));
            self::assertCount($count / 2, $result['team_a']);
            self::assertCount($count / 2, $result['team_b']);
            $ids = array_column(array_merge($result['team_a'], $result['team_b']), 'user_id');
            sort($ids);
            self::assertSame(range(1, $count), $ids);
            self::assertLessThanOrEqual(1, $result['metrics']['skill_difference']);
        }
    }

    public function test_result_is_deterministic_even_if_input_order_changes(): void
    {
        self::assertSame(TeamBalancer::balance($this->players(10)), TeamBalancer::balance(array_reverse($this->players(10))));
    }

    public function test_odd_roster_is_rejected(): void
    {
        $this->expectException(ApiException::class);
        TeamBalancer::balance($this->players(3));
    }

    public function test_more_than_twenty_players_are_rejected(): void
    {
        $this->expectException(ApiException::class);
        TeamBalancer::balance($this->players(22));
    }

    public function test_empty_roster_is_rejected(): void
    {
        $this->expectException(ApiException::class);
        TeamBalancer::balance([]);
    }

    public function test_duplicate_player_is_rejected(): void
    {
        $p = $this->players(2);
        $p[1] = $p[0];
        $this->expectException(\InvalidArgumentException::class);
        TeamBalancer::balance($p);
    }
}
