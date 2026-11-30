<?php

namespace Tests\Unit;

use App\Domain\FeeSplitter;
use PHPUnit\Framework\TestCase;

final class FeeSplitterTest extends TestCase
{
    public function test_uneven_fee_is_distributed_without_losing_a_cent(): void
    {
        self::assertSame([1 => 34, 2 => 33, 3 => 33], FeeSplitter::split(100, [3, 2, 1]));
    }

    public function test_sum_and_fairness_hold_for_many_costs_and_roster_sizes(): void
    {
        for ($size = 1; $size <= 25; $size++) {
            foreach ([0, 1, 99, 100, 10001, 999999] as $cents) {
                $shares = FeeSplitter::split($cents, range(1, $size));
                self::assertSame($cents, array_sum($shares));
                self::assertLessThanOrEqual(1, max($shares) - min($shares));
            }
        }
    }

    public function test_no_attendees_means_no_shares(): void
    {
        self::assertSame([], FeeSplitter::split(100, []));
    }

    public function test_duplicate_attendee_is_not_charged_twice(): void
    {
        self::assertSame([1 => 100], FeeSplitter::split(100, [1, 1]));
    }

    public function test_negative_total_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        FeeSplitter::split(-1, [1]);
    }
}
