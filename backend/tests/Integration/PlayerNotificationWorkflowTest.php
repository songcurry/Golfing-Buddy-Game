<?php

namespace Tests\Integration;

use App\Enums\NotificationType;
use App\Enums\OutboxStatus;
use App\Logic\Api\OutboxLogic;
use App\Model\GameModel;
use App\Model\InboxNotificationModel;
use App\Model\OutboxEventModel;
use App\Model\PlayerProfileModel;
use App\Model\SignupModel;
use App\Model\UserModel;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PlayerNotificationWorkflowTest extends TestCase
{
    private bool $started = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('BALLMATE_MYSQL_TESTS') !== '1') {
            $this->markTestSkipped('Requires local MySQL.');
        }
        if (config('database.connections.mysql.database') !== 'ballmate') {
            throw new \RuntimeException('Requires ballmate database.');
        }
        DB::beginTransaction();
        $this->started = true;
    }

    protected function tearDown(): void
    {
        if ($this->started) {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }parent::tearDown();
    }

    private function player(): UserModel
    {
        $email = 'v2-'.bin2hex(random_bytes(8)).'@example.invalid';
        $r = $this->postJson('/api/auth/register', ['name' => '测试球友', 'email' => $email, 'password' => 'test-only-password', 'password_confirmation' => 'test-only-password'])->assertCreated();

        return UserModel::findOrFail($r->json('data.user.id'));
    }

    private function game(UserModel $user, int $capacity = 2): int
    {
        $now = get_msectime();

        return $this->actingAs($user)->postJson('/api/games', ['title' => '新功能测试', 'city' => '测试城市', 'court_name' => '测试球场', 'address' => '测试地址', 'format' => 'full', 'intensity' => 'regular', 'capacity' => $capacity, 'estimated_fee_cents' => 0, 'starts_at' => $now + 300000, 'ends_at' => $now + 7200000, 'signup_deadline' => $now + 240000])->assertCreated()->json('data.id');
    }

    private function join(UserModel $user, int $id): OutboxEventModel
    {
        $this->actingAs($user)->postJson("/api/games/$id/join")->assertOk();

        return OutboxEventModel::where('game_id', $id)->where('user_id', $user->id)->firstOrFail();
    }

    public function test_profile_edits_are_owned_and_repeated_edits_use_one_record(): void
    {
        $user = $this->player();
        $payload = ['name' => '新昵称', 'position' => '控球后卫', 'city' => '广州', 'height_cm' => 185, 'skill_level' => 4, 'jersey_number' => '30', 'bio' => '传球第一'];
        $this->postJson('/api/player-profile', $payload)->assertOk()->assertJsonPath('data.user.name', '新昵称');
        $this->postJson('/api/player-profile', $payload)->assertOk();
        self::assertSame(1, PlayerProfileModel::where('user_id', $user->id)->count());
        $this->getJson('/api/player-center')->assertOk()->assertJsonPath('data.profile.skill_level', 4)->assertJsonPath('data.stats.attendance_rate', null);
        $this->postJson('/api/player-profile', [...$payload, 'skill_level' => 9])->assertUnprocessable();
    }

    public function test_registration_event_and_signup_roll_back_together(): void
    {
        $user = $this->player();
        $id = $this->game($user);
        try {
            DB::transaction(function () use ($user, $id) {
                $this->join($user, $id);
                throw new \RuntimeException('rollback test');
            });
        } catch (\RuntimeException $e) {
            self::assertSame('rollback test', $e->getMessage());
        }
        self::assertSame(0, SignupModel::where('game_id', $id)->count());
        self::assertSame(0, OutboxEventModel::where('game_id', $id)->count());
    }

    public function test_duplicate_requests_and_deliveries_generate_one_notification(): void
    {
        $user = $this->player();
        $id = $this->game($user);
        $event = $this->join($user, $id);
        $this->join($user, $id);
        self::assertSame(1, OutboxEventModel::where('game_id', $id)->count());
        self::assertTrue(OutboxLogic::deliver($event->id));
        self::assertTrue(OutboxLogic::deliver($event->id));
        self::assertSame(1, InboxNotificationModel::where('outbox_id', $event->id)->count());
        self::assertSame(1, $event->fresh()->attempts);
    }

    public function test_promotion_creates_a_message_and_stale_waitlist_message_is_suppressed(): void
    {
        $a = $this->player();
        $b = $this->player();
        $c = $this->player();
        $id = $this->game($a);
        $this->join($a, $id);
        $this->join($b, $id);
        $waiting = $this->join($c, $id);
        $this->actingAs($a)->postJson("/api/games/$id/leave")->assertOk();
        self::assertTrue(OutboxLogic::deliver($waiting->id));
        self::assertSame(OutboxStatus::SUPPRESSED, $waiting->fresh()->status);
        $promoted = OutboxEventModel::where('game_id', $id)->where('type', NotificationType::PROMOTED)->firstOrFail();
        self::assertSame($c->id, $promoted->user_id);
        self::assertTrue(OutboxLogic::deliver($promoted->id));
        self::assertSame(1, InboxNotificationModel::where('outbox_id', $promoted->id)->count());
    }

    public function test_cancelled_game_suppresses_reminders_but_delivers_cancellation(): void
    {
        $user = $this->player();
        $id = $this->game($user);
        $this->join($user, $id);
        OutboxLogic::reminders();
        OutboxLogic::reminders();
        $events = OutboxEventModel::where('game_id', $id)->where('type', NotificationType::REMINDER)->get();
        self::assertCount(1, $events);
        $this->postJson("/api/games/$id/cancel")->assertOk();
        OutboxLogic::deliver($events[0]->id);
        self::assertSame(OutboxStatus::SUPPRESSED, $events[0]->fresh()->status);
        $cancel = OutboxEventModel::where('game_id', $id)->where('type', NotificationType::CANCELLED)->firstOrFail();
        self::assertTrue(OutboxLogic::deliver($cancel->id));
        self::assertSame(OutboxStatus::DELIVERED, $cancel->fresh()->status);
    }

    public function test_retry_backoff_and_organizer_dead_letter_recovery(): void
    {
        $owner = $this->player();
        $other = $this->player();
        $id = $this->game($owner);
        $event = $this->join($owner, $id);
        for ($i = 0; $i < 5; $i++) {
            OutboxLogic::recordFailure($event->id, new \RuntimeException('temporary test error'));
        }
        $event->refresh();
        self::assertSame(OutboxStatus::FAILED, $event->status);
        self::assertGreaterThan(get_msectime(), $event->available_at);
        $this->actingAs($other)->postJson("/api/games/$id/deliveries/{$event->id}/retry")->assertForbidden();
        $this->actingAs($owner)->postJson("/api/games/$id/deliveries/{$event->id}/retry")->assertOk();
        self::assertSame(0, $event->fresh()->attempts);
        self::assertTrue(OutboxLogic::deliver($event->id));
        $this->getJson("/api/games/$id/deliveries")->assertOk()->assertJsonPath('data.counts.delivered', 1);
    }

    public function test_notifications_are_private_and_read_is_idempotent(): void
    {
        $owner = $this->player();
        $other = $this->player();
        $id = $this->game($owner);
        $event = $this->join($owner, $id);
        OutboxLogic::deliver($event->id);
        $notice = InboxNotificationModel::where('outbox_id', $event->id)->firstOrFail();
        $this->actingAs($other)->getJson('/api/notifications/summary')->assertJsonPath('data.unread_count', 0);
        $this->postJson("/api/notifications/{$notice->id}/read")->assertNotFound();
        $this->actingAs($owner)->getJson('/api/notifications?unread=1')->assertOk()->assertJsonPath('meta.total', 1);
        $this->postJson("/api/notifications/{$notice->id}/read")->assertOk();
        $first = $notice->fresh()->read_at;
        $this->postJson("/api/notifications/{$notice->id}/read")->assertOk();
        self::assertSame($first, $notice->fresh()->read_at);
        $this->getJson('/api/notifications/summary')->assertJsonPath('data.unread_count', 0);
    }

    public function test_lineup_requires_checked_in_roster_and_detects_profile_changes(): void
    {
        $players = [$this->player(), $this->player(), $this->player(), $this->player()];
        $owner = $players[0];
        $id = $this->game($owner, 4);
        $this->postJson("/api/games/$id/balance-teams")->assertUnprocessable();
        foreach ($players as $p) {
            $this->join($p, $id);
            $this->actingAs($owner)->postJson("/api/games/$id/check-ins/{$p->id}")->assertOk();
        }
        $this->actingAs($players[1])->postJson("/api/games/$id/balance-teams")->assertForbidden();
        $this->actingAs($owner)->postJson("/api/games/$id/balance-teams")->assertOk()->assertJsonCount(2, 'data.teams.team_a')->assertJsonCount(2, 'data.teams.team_b');
        $this->getJson("/api/games/$id/lineup")->assertJsonPath('data.is_stale', false);
        $this->postJson('/api/player-profile', ['name' => '新名字', 'position' => '中锋', 'city' => '', 'height_cm' => 210, 'skill_level' => 5, 'jersey_number' => '9', 'bio' => ''])->assertOk();
        $this->getJson("/api/games/$id/lineup")->assertJsonPath('data.is_stale', true);
    }

    public function test_rejoin_does_not_deliver_the_previous_signup_cycle_message(): void
    {
        $user = $this->player();
        $id = $this->game($user);
        $old = $this->join($user, $id);
        $this->postJson("/api/games/$id/leave")->assertOk();
        $this->join($user, $id);
        OutboxLogic::deliver($old->id);
        self::assertSame(OutboxStatus::SUPPRESSED, $old->fresh()->status);
    }

    public function test_fresh_queue_lease_is_not_dispatched_twice(): void
    {
        config(['queue.default' => 'sync']);
        $user = $this->player();
        $id = $this->game($user);
        $event = $this->join($user, $id);
        $event->queued_at = get_msectime();
        $event->save();
        self::assertSame(0, OutboxLogic::pump(100, $id));
        $event->queued_at = get_msectime() - config('ballmate.outbox_lease_ms') - 1;
        $event->save();
        self::assertSame(1, OutboxLogic::pump(100, $id));
        self::assertSame(OutboxStatus::DELIVERED, $event->fresh()->status);
    }

    public function test_player_stats_exclude_cancelled_games_and_share_actual_cost(): void
    {
        $a = $this->player();
        $b = $this->player();
        $id = $this->game($a);
        $this->join($a, $id);
        $this->join($b, $id);
        $this->actingAs($a)->postJson("/api/games/$id/check-ins/{$a->id}")->assertOk();
        $g = GameModel::findOrFail($id);
        $g->starts_at = get_msectime() - 1;
        $g->save();
        $this->postJson("/api/games/$id/finish", ['actual_cost_cents' => 1200])->assertOk();
        $this->getJson('/api/player-center')->assertJsonPath('data.stats.attended_games', 1)->assertJsonPath('data.stats.attendance_rate', 100)->assertJsonPath('data.stats.total_fee_cents', 1200);
        $this->actingAs($b)->getJson('/api/player-center')->assertJsonPath('data.stats.no_show_games',1)->assertJsonPath('data.stats.attendance_rate',0);
        $cancelled = $this->game($a);
        $this->join($b,$cancelled);
        $this->actingAs($a)->postJson("/api/games/$cancelled/cancel")->assertOk();
        $this->actingAs($b)->getJson('/api/player-center')->assertJsonPath('data.stats.completed_games',1);
    }
}
