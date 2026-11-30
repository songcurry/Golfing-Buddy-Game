<?php

namespace App\Logic\Api;

use App\Domain\TeamBalancer;
use App\Enums\GameStatus;
use App\Enums\OutboxStatus;
use App\Enums\SignupStatus;
use App\Exceptions\ApiException;
use App\Model\GameLineupModel;
use App\Model\GameModel;
use App\Model\OutboxEventModel;
use Illuminate\Support\Facades\DB;

class GameOperationsLogic
{
    public static function lineup(int $id): ?array
    {
        $game = self::find($id);
        $lineup = GameLineupModel::where('is_on', 1)->where('game_id', $id)->first();
        if (! $lineup) {
            return null;
        }

        return ['teams' => $lineup->lineup_json, 'is_stale' => $lineup->roster_hash !== self::hash(self::players($game)), 'generated_at' => $lineup->updated_at];
    }

    public static function balance(int $id): array
    {
        return DB::transaction(function () use ($id) {
            $game = self::find($id, true);
            self::organizer($game);
            if ($game->status !== GameStatus::OPEN) {
                throw new ApiException('只有进行中的球局可以分队');
            }
            $players = self::players($game);
            $teams = TeamBalancer::balance($players);
            $lineup = GameLineupModel::where('is_on', 1)->where('game_id', $id)->first() ?? new GameLineupModel;
            set_save_data($lineup, ['game_id' => $id, 'created_by' => request()->user()->id, 'roster_hash' => self::hash($players), 'lineup_json' => $teams]);
            $lineup->save();

            return ['teams' => $teams, 'is_stale' => false, 'generated_at' => $lineup->updated_at];
        }, 3);
    }

    public static function deliveries(int $id): array
    {
        $game = self::find($id);
        self::organizer($game);
        $query = OutboxEventModel::where('is_on', 1)->where('game_id', $id);
        $counts = (clone $query)->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status')->map(fn ($n) => (int) $n)->all();
        $failed = (clone $query)->where('status', OutboxStatus::FAILED)->orderByDesc('id')->limit(10)->get(['id', 'type', 'attempts', 'updated_at'])->toArray();

        return ['counts' => $counts, 'failed_events' => $failed];
    }

    public static function retry(int $id, int $eventId): void
    {
        DB::transaction(function () use ($id, $eventId) {
            $game = self::find($id, true);
            self::organizer($game);
            $event = OutboxEventModel::where('is_on', 1)->where('game_id', $id)->lockForUpdate()->find($eventId);
            if (! $event) {
                throw new ApiException('投递记录不存在', 404);
            }
            if ($event->status !== OutboxStatus::FAILED) {
                throw new ApiException('仅失败的投递可以重试');
            }
            set_save_data($event, ['status' => OutboxStatus::PENDING, 'attempts' => 0, 'queued_at' => 0, 'available_at' => get_msectime(), 'processed_at' => 0, 'last_error' => '']);
            $event->save();
        }, 3);
    }

    private static function find(int $id, bool $lock = false): GameModel
    {
        $query = GameModel::where('is_on', 1);
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->find($id) ?? throw new ApiException('球局不存在', 404);
    }

    private static function organizer(GameModel $game): void
    {
        if ($game->organizer_id !== request()->user()->id) {
            throw new ApiException('只有组织者可以操作', 403);
        }
    }

    private static function players(GameModel $game): array
    {
        return $game->signups()->where('status', SignupStatus::CONFIRMED)->where('checked_in_at', '>', 0)->with('user.profile')->get()->map(fn ($s) => [
            'user_id' => $s->user_id, 'name' => $s->user?->name ?? '球友', 'position' => $s->user?->position ?? '不限',
            'height_cm' => $s->user?->profile?->height_cm ?? 175, 'skill_level' => $s->user?->profile?->skill_level ?? 3, 'jersey_number' => $s->user?->profile?->jersey_number ?? '',
        ])->all();
    }

    private static function hash(array $players): string
    {
        usort($players, fn ($a, $b) => $a['user_id'] <=> $b['user_id']);

        return hash('sha256', json_encode($players, JSON_THROW_ON_ERROR));
    }
}
