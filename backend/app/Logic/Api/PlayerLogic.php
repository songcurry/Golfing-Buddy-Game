<?php

namespace App\Logic\Api;

use App\Domain\FeeSplitter;
use App\Enums\GameStatus;
use App\Enums\SignupStatus;
use App\Model\GameModel;
use App\Model\PlayerProfileModel;
use App\Model\SignupModel;
use App\Model\UserModel;
use Illuminate\Support\Facades\DB;

class PlayerLogic
{
    public static function detail(): array
    {
        $user = request()->user();
        $profile = PlayerProfileModel::where('is_on', 1)->where('user_id', $user->id)->first();
        $completed = SignupModel::where('is_on', 1)->where('user_id', $user->id)->where('status', SignupStatus::CONFIRMED)
            ->whereHas('game', fn ($q) => $q->where('status', GameStatus::FINISHED))
            ->with(['game.signups' => fn ($q) => $q->where('status', SignupStatus::CONFIRMED)->where('checked_in_at', '>', 0)])->get();
        $attended = $completed->filter(fn ($s) => $s->checked_in_at > 0);
        $fees = 0;
        foreach ($attended as $signup) {
            $split = FeeSplitter::split($signup->game->actual_cost_cents, $signup->game->signups->pluck('user_id')->all());
            $fees += $split[$user->id] ?? 0;
        }
        $recent = SignupModel::where('is_on', 1)->where('user_id', $user->id)->with('game')->orderByDesc('updated_at')->limit(5)->get()->filter(fn ($s) => $s->game !== null)->map(fn ($s) => ['id' => $s->game_id, 'title' => $s->game->title, 'court_name' => $s->game->court_name, 'starts_at' => $s->game->starts_at, 'status' => $s->game->status, 'signup_status' => $s->status, 'checked_in' => $s->checked_in_at > 0])->values()->all();

        return [
            'user' => $user,
            'profile' => $profile?->toArray() ?? ['city' => '', 'height_cm' => 175, 'skill_level' => 3, 'jersey_number' => '', 'bio' => ''],
            'stats' => ['organized_games' => GameModel::where('is_on', 1)->where('organizer_id', $user->id)->count(), 'completed_games' => $completed->count(), 'attended_games' => $attended->count(), 'no_show_games' => $completed->count() - $attended->count(), 'attendance_rate' => $completed->count() ? round($attended->count() / $completed->count() * 100, 1) : null, 'total_fee_cents' => $fees],
            'recent_games' => $recent,
        ];
    }

    public static function edit(array $data): UserModel
    {
        return DB::transaction(function () use ($data) {
            $user = UserModel::where('is_on', 1)->lockForUpdate()->findOrFail(request()->user()->id);
            set_save_data($user, ['name' => $data['name'], 'position' => $data['position']]);
            $user->save();
            $profile = PlayerProfileModel::where('is_on', 1)->where('user_id', $user->id)->first() ?? new PlayerProfileModel;
            unset($data['name'], $data['position']);
            set_save_data($profile, array_merge($data, ['user_id' => $user->id]));
            $profile->save();

            return $user;
        }, 3);
    }
}
