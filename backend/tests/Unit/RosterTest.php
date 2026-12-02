<?php

namespace Tests\Unit;

use App\Domain\Roster;
use App\Enums\SignupStatus as Status;
use App\Exceptions\ApiException;
use PHPUnit\Framework\TestCase;

final class RosterTest extends TestCase
{
    public function test_capacity_is_never_exceeded_under_a_sequence_of_joins(): void
    {
        $roster = new Roster(10);
        for ($id = 1; $id <= 100; $id++) {
            $roster->join($id, 1000 + $id);
        }
        self::assertSame(10, $roster->countConfirmed());
        self::assertCount(90, array_filter($roster->members(), fn ($row) => $row['status'] === Status::WAITLISTED));
    }

    public function test_repeated_join_is_idempotent_and_keeps_original_queue_time(): void
    {
        $roster = new Roster(1);
        $roster->join(1, 100);
        $first = $roster->join(2, 200);
        self::assertSame($first, $roster->join(2, 300));
        self::assertCount(2, $roster->members());
    }

    public function test_exit_promotes_the_earliest_waiter(): void
    {
        $roster = new Roster(1);
        $roster->join(1, 100);
        $roster->join(2, 200);
        $roster->join(3, 300);
        self::assertSame(2, $roster->leave(1));
        self::assertSame(1, $roster->countConfirmed());
        self::assertSame(Status::CONFIRMED, $roster->members()[1]['status']);
        self::assertSame(Status::WAITLISTED, $roster->members()[2]['status']);
    }

    public function test_equal_millisecond_queue_times_use_database_id_for_stable_order(): void
    {
        $roster = new Roster(1, [
            ['id' => 1, 'user_id' => 1, 'status' => Status::CONFIRMED, 'queued_at' => 100, 'checked_in_at' => 0],
            ['id' => 8, 'user_id' => 8, 'status' => Status::WAITLISTED, 'queued_at' => 200, 'checked_in_at' => 0],
            ['id' => 4, 'user_id' => 4, 'status' => Status::WAITLISTED, 'queued_at' => 200, 'checked_in_at' => 0],
        ]);
        self::assertSame(4, $roster->leave(1));
    }

    public function test_cancelled_waiter_rejoins_at_the_back(): void
    {
        $roster = new Roster(1);
        $roster->join(1, 100);
        $roster->join(2, 200);
        $roster->join(3, 300);
        $roster->leave(2);
        $roster->join(2, 400);
        self::assertSame(3, $roster->leave(1));
    }

    public function test_rejoining_in_same_millisecond_does_not_jump_the_queue(): void
    {
        $roster = new Roster(1);
        $roster->join(1, 100);
        $roster->join(2, 100);
        $roster->join(3, 100);
        $roster->leave(2);
        $roster->join(2, 100);
        self::assertSame(3, $roster->leave(1));
    }

    public function test_leaving_waitlist_does_not_promote_another_member(): void
    {
        $roster = new Roster(1);
        $roster->join(1, 100);
        $roster->join(2, 200);
        $roster->join(3, 300);
        self::assertNull($roster->leave(2));
        self::assertSame(1, $roster->countConfirmed());
        self::assertSame(Status::WAITLISTED, $roster->members()[2]['status']);
    }

    public function test_repeated_exit_does_not_promote_twice(): void
    {
        $roster = new Roster(1);
        $roster->join(1, 100);
        $roster->join(2, 200);
        $roster->join(3, 300);
        $roster->leave(1);
        self::assertNull($roster->leave(1));
        self::assertSame(1, $roster->countConfirmed());
    }

    public function test_repeated_checkin_preserves_first_checkin_time(): void
    {
        $roster = new Roster(1);
        $roster->join(1, 100);
        $roster->checkIn(1, 200);
        $roster->checkIn(1, 300);
        self::assertSame(200, $roster->members()[0]['checked_in_at']);
    }

    public function test_waiter_cannot_check_in(): void
    {
        $roster = new Roster(1);
        $roster->join(1, 100);
        $roster->join(2, 200);
        $this->expectException(ApiException::class);
        $roster->checkIn(2, 300);
    }

    public function test_unregistered_player_cannot_check_in(): void
    {
        $this->expectException(ApiException::class);
        (new Roster(1))->checkIn(1, 300);
    }

    public function test_cancellation_clears_active_roster_and_checkins(): void
    {
        $roster = new Roster(1);
        $roster->join(1, 100);
        $roster->join(2, 200);
        $roster->checkIn(1, 250);
        $roster->cancelAll();
        self::assertSame(0, $roster->countConfirmed());
        foreach ($roster->members() as $member) {
            self::assertSame(Status::CANCELLED, $member['status']);
            self::assertSame(0, $member['checked_in_at']);
        }
    }

    public function test_invalid_capacity_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Roster(0);
    }

    public function test_increasing_capacity_promotes_multiple_waiters_in_stable_order(): void
    {
        $roster = new Roster(1, [
            ['id' => 1, 'user_id' => 1, 'status' => Status::CONFIRMED, 'queued_at' => 100, 'checked_in_at' => 0],
            ['id' => 8, 'user_id' => 8, 'status' => Status::WAITLISTED, 'queued_at' => 200, 'checked_in_at' => 0],
            ['id' => 4, 'user_id' => 4, 'status' => Status::WAITLISTED, 'queued_at' => 200, 'checked_in_at' => 0],
            ['id' => 2, 'user_id' => 2, 'status' => Status::CANCELLED, 'queued_at' => 150, 'checked_in_at' => 0],
        ]);
        self::assertSame([4, 8], array_column($roster->resize(3), 'user_id'));
        self::assertSame(3, $roster->countConfirmed());
        self::assertSame([], $roster->resize(3));
        self::assertSame(Status::WAITLISTED, $roster->join(9, 300)['status']);
    }

    public function test_capacity_cannot_shrink_below_confirmed_count(): void
    {
        $roster = new Roster(3);
        $roster->join(1, 100);
        $roster->join(2, 200);
        $this->expectException(ApiException::class);
        $roster->resize(1);
    }
}
