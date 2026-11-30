<?php

namespace App\Logic\Api;

use App\Domain\FeeSplitter;
use App\Domain\Roster;
use App\Enums\GameStatus;
use App\Enums\NotificationType;
use App\Enums\SignupStatus;
use App\Exceptions\ApiException;
use App\Model\GameModel;
use App\Model\SignupModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class GameLogic
{
    public static function list(array $data)
    {
        $userId = request()->user()?->id;
        $query = GameModel::where('is_on', 1)->with('organizer:id,name,position');
        if (($data['scope'] ?? '') === 'mine') {
            if (! $userId) {
                throw new ApiException('请先登录', 401);
            }
            $query->where(fn ($q) => $q->where('organizer_id', $userId)->orWhereHas('signups', fn ($s) => $s->where('user_id', $userId)));
        } else {
            $query->where('status', GameStatus::OPEN)->where('ends_at', '>', get_msectime());
        }
        if (! empty($data['city'])) {
            $query->where('city', $data['city']);
        }
        if (! empty($data['format'])) {
            $query->where('format', $data['format']);
        }
        if (! empty($data['intensity'])) {
            $query->where('intensity', $data['intensity']);
        }
        if (! empty($data['date'])) {
            $start = CarbonImmutable::parse($data['date'], config('app.timezone'))->startOfDay();
            $query->whereBetween('starts_at', [$start->getTimestampMs(), $start->endOfDay()->getTimestampMs()]);
        }
        $query->withCount(['signups as confirmed_count' => fn ($q) => $q->where('status', SignupStatus::CONFIRMED), 'signups as waitlisted_count' => fn ($q) => $q->where('status', SignupStatus::WAITLISTED)]);
        if ($userId) {
            $query->with(['signups' => fn ($q) => $q->where('user_id', $userId)]);
        }

        return $query->orderBy('starts_at')->orderBy('id')->paginate(15)->through(function ($game) use ($userId) {
            $result = $game->toArray();
            $result['my_signup'] = $userId ? $game->signups->first()?->toArray() : null;
            unset($result['signups']);

            return $result;
        });
    }

    public static function detail(int $id): array
    {
        $game = self::find($id);
        $game->load('organizer:id,name,position', 'signups.user:id,name,position');
        $members = $game->signups->sortBy([['queued_at', 'asc'], ['id', 'asc']])->values();
        $userId = request()->user()?->id;
        $isOrganizer = $userId === $game->organizer_id;
        $active = $members->where('status', '!=', SignupStatus::CANCELLED);
        $attendees = $active->filter(fn ($row) => $row->checked_in_at > 0);
        $fees = FeeSplitter::split($game->actual_cost_cents, $attendees->pluck('user_id')->all());
        $result = $game->toArray();
        unset($result['signups']);
        $result['confirmed_count'] = $active->where('status', SignupStatus::CONFIRMED)->count();
        $result['waitlisted_count'] = $active->where('status', SignupStatus::WAITLISTED)->count();
        $result['my_signup'] = $members->firstWhere('user_id', $userId)?->toArray();
        $result['is_organizer'] = $isOrganizer;
        $result['can_join'] = $game->status === GameStatus::OPEN && get_msectime() < $game->signup_deadline;
        $result['can_check_in'] = $isOrganizer && $game->status === GameStatus::OPEN && get_msectime() >= $game->starts_at - 1800000 && get_msectime() <= $game->ends_at;
        $result['members'] = $active->map(function ($row) use ($fees) {
            return ['user_id' => $row->user_id, 'name' => $row->user?->name ?? '已注销球友', 'position' => $row->user?->position ?? '不限', 'status' => $row->status, 'checked_in_at' => $row->checked_in_at, 'fee_cents' => $fees[$row->user_id] ?? 0];
        })->values()->all();

        return $result;
    }

    public static function store(array $data): array
    {
        $now = get_msectime();
        if ($data['starts_at'] <= $now) {
            throw new ApiException('开打时间必须晚于现在');
        }
        if ($data['ends_at'] <= $data['starts_at']) {
            throw new ApiException('结束时间必须晚于开打时间');
        }
        if ($data['signup_deadline'] <= $now || $data['signup_deadline'] > $data['starts_at']) {
            throw new ApiException('报名截止时间应晚于现在，且不晚于开打时间');
        }
        $game = new GameModel;
        set_save_data($game, array_merge($data, ['organizer_id' => request()->user()->id, 'status' => GameStatus::OPEN, 'actual_cost_cents' => 0]));
        $game->save();

        return ['id' => $game->id];
    }

    public static function join(int $id): array
    {
        return DB::transaction(function () use ($id) {
            $game = self::find($id, true);
            self::assertOpen($game);
            if (get_msectime() >= $game->signup_deadline) {
                throw new ApiException('报名已截止');
            }
            $roster = self::roster($game);
            $member = $roster->join(request()->user()->id, get_msectime());
            self::persist($game, $roster);
            if ($roster->changes()) {
                $type = $member['status'] === SignupStatus::CONFIRMED ? NotificationType::CONFIRMED : NotificationType::WAITLISTED;
                OutboxLogic::record($game, request()->user()->id, $type, "signup:{$game->id}:{$member['user_id']}:{$member['queued_at']}:{$member['status']}", $member['status'] === SignupStatus::CONFIRMED ? '报名成功' : '已加入候补', "你已加入「{$game->title}」，可在球局详情查看最新名单。", ['signup_queued_at' => $member['queued_at']]);
            }

            return ['status' => $member['status']];
        }, 3);
    }

    public static function leave(int $id): void
    {
        DB::transaction(function () use ($id) {
            $game = self::find($id, true);
            self::assertOpen($game);
            if (get_msectime() >= $game->starts_at) {
                throw new ApiException('球局已开始，不能自行退出');
            }
            $roster = self::roster($game);
            $promoted = $roster->leave(request()->user()->id);
            self::persist($game, $roster);
            if ($promoted !== null) {
                $member = collect($roster->members())->firstWhere('user_id', $promoted);
                OutboxLogic::record($game, $promoted, NotificationType::PROMOTED, "promoted:{$game->id}:{$promoted}:{$member['queued_at']}", '候补递补成功', "「{$game->title}」有空位，你已成为正式球友，记得按时到场。", ['signup_queued_at' => $member['queued_at']]);
            }
        }, 3);
    }

    public static function checkIn(int $id, int $userId): void
    {
        DB::transaction(function () use ($id, $userId) {
            $game = self::find($id, true);
            self::assertOrganizer($game);
            self::assertOpen($game);
            $now = get_msectime();
            if ($now < $game->starts_at - 1800000 || $now > $game->ends_at) {
                throw new ApiException('签到开放时间为开打前 30 分钟至球局结束');
            }
            $roster = self::roster($game);
            $roster->checkIn($userId, $now);
            self::persist($game, $roster);
        }, 3);
    }

    public static function cancel(int $id): void
    {
        DB::transaction(function () use ($id) {
            $game = self::find($id, true);
            self::assertOrganizer($game);
            if ($game->status === GameStatus::CANCELLED) {
                return;
            }
            self::assertOpen($game);
            $roster = self::roster($game);
            foreach ($roster->members() as $member) {
                if ($member['status'] !== SignupStatus::CANCELLED) {
                    OutboxLogic::record($game, $member['user_id'], NotificationType::CANCELLED, "cancelled:{$game->id}:{$member['user_id']}", '球局已取消', "组织者取消了「{$game->title}」，请查看其他球局。");
                }
            }
            $roster->cancelAll();
            self::persist($game, $roster);
            $game->status = GameStatus::CANCELLED;
            $game->save();
        }, 3);
    }

    public static function finish(array $data, int $id): void
    {
        DB::transaction(function () use ($data, $id) {
            $game = self::find($id, true);
            self::assertOrganizer($game);
            self::assertOpen($game);
            if (get_msectime() < $game->starts_at) {
                throw new ApiException('球局尚未开始');
            }
            $attendees = $game->signups()->where('status', SignupStatus::CONFIRMED)->where('checked_in_at', '>', 0)->count();
            if ($data['actual_cost_cents'] > 0 && $attendees === 0) {
                throw new ApiException('请先确认到场人员，再记录 AA 费用');
            }
            set_save_data($game, array_merge($data, ['status' => GameStatus::FINISHED]));
            $game->save();
            foreach ($game->signups()->where('status', SignupStatus::CONFIRMED)->get() as $signup) {
                OutboxLogic::record($game, $signup->user_id, NotificationType::FINISHED, "finished:{$game->id}:{$signup->user_id}", '球局已结束', "「{$game->title}」已结束，比分和 AA 费用已更新，球场下次见。");
            }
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

    private static function assertOpen(GameModel $game): void
    {
        if ($game->status !== GameStatus::OPEN) {
            throw new ApiException('球局已结束或已取消');
        }
    }

    private static function assertOrganizer(GameModel $game): void
    {
        if ($game->organizer_id !== request()->user()->id) {
            throw new ApiException('只有组织者可以操作', 403);
        }
    }

    private static function roster(GameModel $game): Roster
    {
        // Every roster writer obtains the game lock first, including check-in and cancellation.
        return new Roster($game->capacity, $game->signups()->lockForUpdate()->orderBy('id')->get(['id', 'user_id', 'status', 'queued_at', 'checked_in_at'])->toArray());
    }

    private static function persist(GameModel $game, Roster $roster): void
    {
        foreach ($roster->changes() as $member) {
            $signup = isset($member['id']) ? SignupModel::findOrFail($member['id']) : new SignupModel;
            unset($member['id']);
            set_save_data($signup, array_merge($member, ['game_id' => $game->id]));
            $signup->save();
        }
    }
}
