<?php

namespace Tests\Integration;

use App\Enums\GameStatus;
use App\Enums\NotificationType;
use App\Enums\OutboxStatus;
use App\Enums\SignupStatus;
use App\Logic\Api\GameLogic;
use App\Logic\Api\OutboxLogic;
use App\Model\GameModel;
use App\Model\InboxNotificationModel;
use App\Model\OutboxEventModel;
use App\Model\SignupModel;
use App\Model\UserModel;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class GameEditingWorkflowTest extends TestCase
{
    private bool $started = false;

    private UserModel $owner;

    private GameModel $game;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('BALLMATE_MYSQL_TESTS') !== '1') {
            $this->markTestSkipped('Requires local MySQL.');
        }
        if (config('database.connections.mysql.database') !== 'ballmate') {
            throw new \RuntimeException('Requires dedicated ballmate database.');
        }
        DB::beginTransaction();
        $this->started = true;
        $this->owner = $this->player();
        $now = get_msectime();
        $id = $this->actingAs($this->owner)->postJson('/api/games', [
            'title' => '编辑流程测试', 'city' => '上海', 'court_name' => '原球场', 'address' => '原地址',
            'format' => 'full', 'intensity' => 'regular', 'capacity' => 2, 'estimated_fee_cents' => 1000,
            'starts_at' => $now + 300000, 'ends_at' => $now + 7200000, 'signup_deadline' => $now + 240000,
            'description' => '仅存在于回滚事务内',
        ])->assertCreated()->json('data.id');
        $this->game = GameModel::findOrFail($id);
    }

    protected function tearDown(): void
    {
        if ($this->started) {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }
        parent::tearDown();
    }

    private function player(): UserModel
    {
        return UserModel::create(['name' => '编辑测试球友', 'email' => 'edit-'.bin2hex(random_bytes(8)).'@example.invalid', 'password' => 'unused-test-hash', 'position' => '不限']);
    }

    private function payload(array $changes = []): array
    {
        return array_replace($this->game->fresh()->only(['title', 'city', 'court_name', 'address', 'format', 'intensity', 'capacity', 'estimated_fee_cents', 'starts_at', 'ends_at', 'signup_deadline', 'description', 'updated_at']), $changes);
    }

    private function edit(array $changes = [])
    {
        return $this->actingAs($this->owner)->postJson('/api/games/'.$this->game->id, $this->payload($changes));
    }

    private function join(UserModel $user): void
    {
        $this->actingAs($user)->postJson('/api/games/'.$this->game->id.'/join')->assertOk();
    }

    private function updates()
    {
        return OutboxEventModel::where('game_id', $this->game->id)->where('type', NotificationType::UPDATED);
    }

    public function test_edit_preserves_roster_and_notifies_confirmed_and_waitlisted_but_not_cancelled_members(): void
    {
        $players = [$this->player(), $this->player(), $this->player(), $this->player()];
        foreach ($players as $player) {
            $this->join($player);
        }
        $this->postJson('/api/games/'.$this->game->id.'/leave')->assertOk();
        $before = SignupModel::where('game_id', $this->game->id)->get()->toArray();
        $this->edit(['court_name' => '新球场', 'address' => '新地址', 'estimated_fee_cents' => 2200])->assertOk();
        self::assertSame($before, SignupModel::where('game_id', $this->game->id)->get()->toArray());
        self::assertSame(3, $this->updates()->count());
        foreach ($this->updates()->get() as $event) {
            self::assertTrue(OutboxLogic::deliver($event->id));
            self::assertSame(OutboxStatus::DELIVERED, $event->fresh()->status);
            self::assertStringContainsString('新球场', $event->payload_json['body']);
        }
        self::assertSame(0, $this->updates()->where('user_id', $players[3]->id)->count());
        $this->getJson('/api/games/'.$this->game->id)->assertJsonPath('data.can_edit', true);
    }

    public function test_capacity_increase_promotes_waiters_and_shrink_never_removes_confirmed_players(): void
    {
        $players = [$this->player(), $this->player(), $this->player(), $this->player(), $this->player()];
        foreach ($players as $player) {
            $this->join($player);
        }
        $this->edit(['capacity' => 4])->assertOk();
        self::assertSame(array_map(fn ($p) => $p->id, array_slice($players, 0, 4)), SignupModel::where('game_id', $this->game->id)->where('status', SignupStatus::CONFIRMED)->orderBy('queued_at')->pluck('user_id')->all());
        self::assertSame(2, OutboxEventModel::where('game_id', $this->game->id)->where('type', NotificationType::PROMOTED)->count());
        $this->edit(['capacity' => 3])->assertUnprocessable();
        self::assertSame(4, $this->game->fresh()->capacity);
        self::assertSame(5, $this->updates()->count());
    }

    public function test_stale_form_conflicts_and_unchanged_save_does_not_emit_an_event_or_new_version(): void
    {
        $this->join($this->owner);
        $original = $this->payload();
        $this->edit()->assertOk()->assertJsonPath('data.updated_at', $original['updated_at']);
        self::assertSame(0, $this->updates()->count());
        $this->edit(['title' => '已修改名称'])->assertOk();
        $version = $this->game->fresh()->updated_at;
        self::assertGreaterThan($original['updated_at'], $version);
        $this->postJson('/api/games/'.$this->game->id, [...$original, 'address' => '旧表单地址'])->assertStatus(409);
        self::assertSame('原地址', $this->game->fresh()->address);
        $this->edit()->assertOk()->assertJsonPath('data.updated_at', $version);
        self::assertSame(1, $this->updates()->count());
    }

    public function test_only_owner_can_edit_and_input_cannot_change_ownership_or_result(): void
    {
        $other = $this->player();
        $this->actingAs($other)->postJson('/api/games/'.$this->game->id, $this->payload())->assertForbidden();
        $this->edit(['title' => '', 'format' => 'bad', 'updated_at' => null])->assertUnprocessable()->assertJsonValidationErrors(['title', 'format', 'updated_at']);
        $this->edit(['title' => '合法修改', 'organizer_id' => $other->id, 'status' => GameStatus::FINISHED, 'actual_cost_cents' => 9000])->assertOk();
        self::assertSame($this->owner->id, $this->game->fresh()->organizer_id);
        self::assertSame(GameStatus::OPEN, $this->game->fresh()->status);
        self::assertSame(0, $this->game->fresh()->actual_cost_cents);
        $this->postJson('/api/games/2147483647', $this->payload())->assertNotFound();
    }

    public function test_started_cancelled_finished_or_checked_in_game_rejects_editing(): void
    {
        $this->join($this->owner);
        $this->postJson('/api/games/'.$this->game->id.'/check-ins/'.$this->owner->id)->assertOk();
        $this->getJson('/api/games/'.$this->game->id)->assertJsonPath('data.can_edit', false);
        $this->edit(['address' => '不能修改'])->assertUnprocessable();
        SignupModel::where('game_id', $this->game->id)->update(['checked_in_at' => 0]);
        $this->game->starts_at = get_msectime() - 1;
        $this->game->save();
        $this->edit(['starts_at' => get_msectime() + 600000])->assertUnprocessable();
        foreach ([GameStatus::CANCELLED, GameStatus::FINISHED] as $status) {
            $this->game->status = $status;
            $this->game->save();
            $this->edit()->assertUnprocessable();
        }
        self::assertSame(0, $this->updates()->count());
    }

    public function test_time_validation_allows_preserving_a_closed_deadline_and_explicitly_reopening_signup(): void
    {
        $this->edit(['ends_at' => $this->game->starts_at])->assertUnprocessable();
        $this->edit(['signup_deadline' => $this->game->starts_at + 1])->assertUnprocessable();
        $this->edit(['starts_at' => get_msectime() - 1])->assertUnprocessable();
        $this->game->signup_deadline = get_msectime() - 60000;
        $this->game->save();
        $this->edit(['address' => '截止后补充地址'])->assertOk();
        $this->getJson('/api/games/'.$this->game->id)->assertJsonPath('data.can_join', false);
        $this->edit(['signup_deadline' => get_msectime() - 30000])->assertUnprocessable();
        $this->edit(['signup_deadline' => get_msectime() + 120000])->assertOk();
        $this->getJson('/api/games/'.$this->game->id)->assertJsonPath('data.can_join', true);
    }

    public function test_rescheduling_suppresses_old_reminders_and_registers_a_reminder_for_the_new_start(): void
    {
        $this->join($this->owner);
        OutboxLogic::reminders();
        $old = OutboxEventModel::where('game_id', $this->game->id)->where('type', NotificationType::REMINDER)->firstOrFail();
        // Verify reminders produced before this feature (without context) also expire.
        $old->payload_json = ['title' => '球局即将开始', 'body' => '旧提醒'];
        $old->save();
        $this->edit(['starts_at' => get_msectime() + 3600000])->assertOk();
        self::assertTrue(OutboxLogic::deliver($old->id));
        self::assertSame(OutboxStatus::SUPPRESSED, $old->fresh()->status);
        OutboxLogic::reminders();
        self::assertSame(1, OutboxEventModel::where('game_id', $this->game->id)->where('type', NotificationType::REMINDER)->count());
        $this->edit(['starts_at' => get_msectime() + 600000])->assertOk();
        OutboxLogic::reminders();
        OutboxLogic::reminders();
        $events = OutboxEventModel::where('game_id', $this->game->id)->where('type', NotificationType::REMINDER)->get();
        self::assertCount(2, $events);
        self::assertTrue(OutboxLogic::deliver($events[1]->id));
        self::assertSame(OutboxStatus::DELIVERED, $events[1]->fresh()->status);
    }

    public function test_newer_edits_and_departures_suppress_pending_update_notifications(): void
    {
        $this->join($this->owner);
        $this->edit(['address' => '第一版地址'])->assertOk();
        $first = $this->updates()->firstOrFail();
        $this->edit(['address' => '第二版地址'])->assertOk();
        $second = $this->updates()->orderByDesc('id')->firstOrFail();
        self::assertTrue(OutboxLogic::deliver($first->id));
        self::assertSame(OutboxStatus::SUPPRESSED, $first->fresh()->status);
        self::assertTrue(OutboxLogic::deliver($second->id));
        self::assertTrue(OutboxLogic::deliver($second->id));
        self::assertSame(1, InboxNotificationModel::where('outbox_id', $second->id)->count());
        $this->edit(['address' => '第三版地址'])->assertOk();
        $third = $this->updates()->orderByDesc('id')->firstOrFail();
        $this->postJson('/api/games/'.$this->game->id.'/leave')->assertOk();
        $this->join($this->owner);
        self::assertTrue(OutboxLogic::deliver($third->id));
        self::assertSame(OutboxStatus::SUPPRESSED, $third->fresh()->status);
    }

    public function test_edit_promotions_and_notifications_roll_back_together(): void
    {
        foreach ([$this->owner, $this->player(), $this->player()] as $player) {
            $this->join($player);
        }
        $before = $this->payload();
        $this->actingAs($this->owner);
        try {
            DB::transaction(function () {
                GameLogic::edit($this->payload(['capacity' => 3, 'address' => '待回滚地址']), $this->game->id);
                throw new \RuntimeException('rollback edit');
            });
        } catch (\RuntimeException $error) {
            self::assertSame('rollback edit', $error->getMessage());
        }
        self::assertSame($before, $this->payload());
        self::assertSame(1, SignupModel::where('game_id', $this->game->id)->where('status', SignupStatus::WAITLISTED)->count());
        self::assertSame(0, $this->updates()->count());
        self::assertSame(0, OutboxEventModel::where('game_id', $this->game->id)->where('type', NotificationType::PROMOTED)->count());
    }
}
