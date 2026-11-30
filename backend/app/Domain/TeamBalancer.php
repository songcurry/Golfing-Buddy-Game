<?php

namespace App\Domain;

use App\Exceptions\ApiException;

/** Deterministic greedy split, improved by pair swaps. Not a global optimizer. */
final class TeamBalancer
{
    public static function balance(array $players): array
    {
        $count = count($players);
        if ($count < 2 || $count > 20 || $count % 2 !== 0) {
            throw new ApiException('分队需要 2–20 位已签到球友，且人数为偶数');
        }
        if (count(array_unique(array_column($players, 'user_id'))) !== $count) {
            throw new \InvalidArgumentException('Duplicate player.');
        }
        usort($players, fn ($a, $b) => [$b['skill_level'], $b['height_cm'], -$b['user_id']] <=> [$a['skill_level'], $a['height_cm'], -$a['user_id']]);
        $a = [];
        $b = [];
        $size = intdiv($count, 2);
        foreach ($players as $player) {
            if (count($a) >= $size) {
                $b[] = $player;
            } elseif (count($b) >= $size) {
                $a[] = $player;
            } elseif (array_sum(array_column($a, 'skill_level')) <= array_sum(array_column($b, 'skill_level'))) {
                $a[] = $player;
            } else {
                $b[] = $player;
            }
        }
        // Strict improvement means finite termination, with a small hard bound.
        for ($round = 0; $round < 30; $round++) {
            $best = self::cost($a, $b);
            $swap = null;
            foreach ($a as $i => $left) {
                foreach ($b as $j => $right) {
                    $nextA = $a;
                    $nextB = $b;
                    $nextA[$i] = $right;
                    $nextB[$j] = $left;
                    $cost = self::cost($nextA, $nextB);
                    if ($cost < $best) {
                        $best = $cost;
                        $swap = [$i, $j];
                    }
                }
            }
            if ($swap === null) {
                break;
            }
            [$i, $j] = $swap;
            [$a[$i], $b[$j]] = [$b[$j], $a[$i]];
        }
        usort($a, fn ($x, $y) => $x['user_id'] <=> $y['user_id']);
        usort($b, fn ($x, $y) => $x['user_id'] <=> $y['user_id']);

        return ['team_a' => $a, 'team_b' => $b, 'metrics' => [
            'skill_difference' => abs(array_sum(array_column($a, 'skill_level')) - array_sum(array_column($b, 'skill_level'))),
            'height_difference_cm' => abs(array_sum(array_column($a, 'height_cm')) - array_sum(array_column($b, 'height_cm'))),
            'balance_score' => self::cost($a, $b), 'algorithm' => 'greedy_pair_swap_v1',
        ]];
    }

    private static function cost(array $a, array $b): int
    {
        $skill = abs(array_sum(array_column($a, 'skill_level')) - array_sum(array_column($b, 'skill_level')));
        $height = abs(array_sum(array_column($a, 'height_cm')) - array_sum(array_column($b, 'height_cm')));
        $roles = 0;
        foreach (['控球后卫', '得分后卫', '小前锋', '大前锋', '中锋'] as $position) {
            $roles += abs(count(array_filter($a, fn ($p) => $p['position'] === $position)) - count(array_filter($b, fn ($p) => $p['position'] === $position)));
        }

        return $skill * 10000 + $roles * 100 + $height;
    }
}
