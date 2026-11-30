<?php

namespace Tests\Integration;

use App\Enums\GameStatus;
use App\Enums\SignupStatus;
use App\Model\GameModel;
use App\Model\SignupModel;
use App\Model\UserModel;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class MySqlWorkflowTest extends TestCase
{
    private bool $started = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('BALLMATE_MYSQL_TESTS') !== '1') {
            $this->markTestSkipped('Set BALLMATE_MYSQL_TESTS=1 to run against the local development database.');
        }
        if (config('database.connections.mysql.database') !== 'ballmate') {
            throw new \RuntimeException('Integration tests require the dedicated ballmate database.');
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
        }
        parent::tearDown();
    }

    private function player(): UserModel
    {
        $email = 'test-'.bin2hex(random_bytes(8)).'@example.invalid';
        $response = $this->postJson('/api/auth/register', ['name' => '测试球友', 'email' => $email, 'password' => 'test-only-password', 'password_confirmation' => 'test-only-password']);
        $response->assertCreated()->assertJsonStructure(['data' => ['user', 'csrf_token']]);

        return UserModel::findOrFail($response->json('data.user.id'));
    }

    private function game(UserModel $organizer, int $capacity = 2): int
    {
        $now = get_msectime();
        $response = $this->actingAs($organizer)->postJson('/api/games', [
            'title' => '集成测试篮球局', 'city' => '测试城市', 'court_name' => '测试球场', 'address' => '测试地址',
            'format' => 'full', 'intensity' => 'regular', 'capacity' => $capacity, 'estimated_fee_cents' => 1000,
            'starts_at' => $now + 300000, 'ends_at' => $now + 7500000, 'signup_deadline' => $now + 240000, 'description' => '仅在事务中存在的测试数据',
        ]);
        $response->assertCreated();

        return $response->json('data.id');
    }

    public function test_registration_login_and_logout_round_trip(): void
    {
        $player = $this->player();
        $this->getJson('/api/me')->assertJsonPath('data.user.id', $player->id);
        $this->postJson('/api/auth/logout')->assertOk();
        $this->getJson('/api/me')->assertJsonPath('data.user', null);
        $this->postJson('/api/auth/login', ['email' => $player->email, 'password' => 'wrong-password'])->assertUnauthorized();
        $this->postJson('/api/auth/login', ['email' => $player->email, 'password' => 'test-only-password'])->assertOk()->assertJsonPath('data.user.id', $player->id);
    }

    public function test_real_database_roster_flow_is_idempotent_and_promotes_waiters(): void
    {
        $organizer = $this->player();
        $second = $this->player();
        $third = $this->player();
        $id = $this->game($organizer);
        $this->assertSame(0, SignupModel::where('game_id', $id)->count());
        $this->actingAs($organizer)->postJson("/api/games/$id/join")->assertOk()->assertJsonPath('data.status', SignupStatus::CONFIRMED);
        $this->actingAs($second)->postJson("/api/games/$id/join")->assertOk()->assertJsonPath('data.status', SignupStatus::CONFIRMED);
        $this->actingAs($third)->postJson("/api/games/$id/join")->assertOk()->assertJsonPath('data.status', SignupStatus::WAITLISTED);
        $this->postJson("/api/games/$id/join")->assertOk();
        $this->assertSame(3, SignupModel::where('game_id', $id)->count());
        $this->actingAs($organizer)->postJson("/api/games/$id/leave")->assertOk();
        $this->assertSame(SignupStatus::CONFIRMED, SignupModel::where('game_id', $id)->where('user_id', $third->id)->value('status'));
        $this->getJson("/api/games/$id")->assertOk()->assertJsonPath('data.confirmed_count', 2)->assertJsonPath('data.waitlisted_count', 0);
        $this->getJson('/api/games?scope=mine')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_only_organizer_can_check_in_and_cancel(): void
    {
        $organizer = $this->player();
        $player = $this->player();
        $id = $this->game($organizer);
        $this->actingAs($player)->postJson("/api/games/$id/join")->assertOk();
        $this->postJson("/api/games/$id/check-ins/{$player->id}")->assertForbidden();
        $this->postJson("/api/games/$id/cancel")->assertForbidden();
        $this->actingAs($organizer)->postJson("/api/games/$id/check-ins/{$player->id}")->assertOk();
        $first = SignupModel::where('game_id', $id)->value('checked_in_at');
        $this->postJson("/api/games/$id/check-ins/{$player->id}")->assertOk();
        $this->assertSame($first, SignupModel::where('game_id', $id)->value('checked_in_at'));
        $this->postJson("/api/games/$id/cancel")->assertOk();
        $this->assertSame(GameStatus::CANCELLED, GameModel::find($id)->status);
        $this->assertSame(SignupStatus::CANCELLED, SignupModel::where('game_id', $id)->value('status'));
        $this->postJson("/api/games/$id/join")->assertUnprocessable();
    }

    public function test_finish_preserves_scores_and_distributes_exact_fee_to_attendees(): void
    {
        $players = [$this->player(), $this->player(), $this->player()];
        $organizer = $players[0];
        $id = $this->game($organizer, 3);
        foreach ($players as $player) {
            $this->actingAs($player)->postJson("/api/games/$id/join")->assertOk();
        }
        foreach ($players as $player) {
            $this->actingAs($organizer)->postJson("/api/games/$id/check-ins/{$player->id}")->assertOk();
        }
        $game = GameModel::find($id);
        $game->starts_at = get_msectime() - 60000;
        $game->save();
        $this->postJson("/api/games/$id/finish", ['actual_cost_cents' => 10000, 'score_a' => 45, 'score_b' => 43])->assertOk();
        $response = $this->getJson("/api/games/$id")->assertOk()->assertJsonPath('data.status', GameStatus::FINISHED)->assertJsonPath('data.score_a', 45);
        $fees = array_column($response->json('data.members'), 'fee_cents');
        sort($fees);
        $this->assertSame([3333, 3333, 3334], $fees);
        $this->postJson("/api/games/$id/check-ins/{$organizer->id}")->assertUnprocessable();
    }

    public function test_closed_deadline_and_started_game_reject_signup_changes(): void
    {
        $organizer = $this->player();
        $id = $this->game($organizer);
        $this->postJson("/api/games/$id/join")->assertOk();
        $game = GameModel::find($id);
        $game->starts_at = get_msectime() - 1;
        $game->signup_deadline = get_msectime() - 2;
        $game->save();
        $this->postJson("/api/games/$id/join")->assertUnprocessable();
        $this->postJson("/api/games/$id/leave")->assertUnprocessable();
    }

    public function test_cannot_allocate_nonzero_cost_without_any_attendees(): void
    {
        $organizer = $this->player();
        $id = $this->game($organizer);
        $game = GameModel::find($id);
        $game->starts_at = get_msectime() - 1;
        $game->save();
        $this->postJson("/api/games/$id/finish", ['actual_cost_cents' => 100])->assertUnprocessable();
        $this->assertSame(GameStatus::OPEN, $game->fresh()->status);
    }
}
